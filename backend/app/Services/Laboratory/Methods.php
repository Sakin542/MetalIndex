<?php

namespace App\Services\Laboratory;

use App\Enums\ConcentrationUnit;
use App\Enums\MethodVersionState as State;
use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Models\AnalyticalMethod;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\LaboratoryMethod;
use App\Models\LaboratoryMethodVersion;
use App\Models\MethodAnalyte;
use App\Models\MethodPerformance;
use App\Models\User;
use App\Services\Units\UnitConverter;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The catalogue of published methods, and what each laboratory makes of them in versions that somebody else approves. */
class Methods
{
    /** What a new version starts with. */
    private const CONTENT = ['technique', 'sop_number', 'changes', 'metal_ids', 'sample_types', 'fractions'];

    public function __construct(private readonly LaboratoryWork $work) {}

    // ---- Catalogue ----

    /** @param  array<string, mixed>  $values  With "metals": [{heavy_metal_id, note?}] and "checked": whether the person looked at the source today */
    public function catalogue(User $actor, ?AnalyticalMethod $method, array $values, ?int $version = null): AnalyticalMethod
    {
        self::mayCatalogue($actor) || LaboratoryAccess::refuse('Only managers and quality people of a laboratory can change the catalogue of methods.');
        $method === null || $method->organization_id !== null || throw ApiException::forbidden('This method is the same for every organization and can only be read.');

        return DB::transaction(function () use ($actor, $method, $values, $version) {
            $m = $method === null ? new AnalyticalMethod : AnalyticalMethod::query()->lockForUpdate()->findOrFail($method->id);
            $version === null || $m->row_version === $version || throw new ApiException('Somebody else changed this in the meantime. Load it again before you save, so their change is not lost.', 409, errorCode: 'edit_conflict');
            AnalyticalMethod::query()->where('method_code', $values['method_code'] ?? $m->method_code)->whereKeyNot($m->id ?? 0)->doesntExist() || throw ValidationException::withMessages(['method_code' => ['There is a method with this code already.']]);
            ($values['replaced_by_id'] ?? null) === null || (int) $values['replaced_by_id'] !== $m->id || throw ValidationException::withMessages(['replaced_by_id' => ['A method cannot replace itself.']]);
            $metals = $values['metals'] ?? null;
            ($values['checked'] ?? false) && $values = [...$values, 'checked_on' => now()->toDateString(), 'checked_by' => $actor->id];
            unset($values['metals'], $values['checked']);
            $new = ! $m->exists;
            $changed = $this->work->save($m, $values, $new ? 'method_added' : 'method_changed', ($new ? 'Added' : 'Changed').' the method '.($values['method_code'] ?? $m->method_code));
            if ($metals !== null) {
                $wanted = collect($metals)->keyBy('heavy_metal_id');
                foreach ($m->analytes()->get() as $row) {
                    $keep = $wanted->pull($row->heavy_metal_id);
                    $keep === null ? $row->delete() : $row->fill(['note' => $keep['note'] ?? null])->save();
                }
                $wanted->each(fn (array $row) => MethodAnalyte::query()->create(['analytical_method_id' => $m->id, 'heavy_metal_id' => $row['heavy_metal_id'], 'note' => $row['note'] ?? null]));
                $changed || $m->touch();
            }
            $this->work->live->note(null, 'method', $m->id, 'catalogue');

            return $m;
        });
    }

    public static function mayCatalogue(User $actor): bool
    {
        $access = LaboratoryAccess::for($actor);

        return $access->runs() || collect($access->access->laboratoryIds())->contains(fn (int $id) => $access->reviews($id));
    }

    // ---- Of a laboratory ----

    /** With its first draft. @param  array<string, mixed>  $values  analytical_method_id or null, kind, code, name and what a version has */
    public function create(User $actor, Laboratory $laboratory, array $values, string $key): LaboratoryMethod
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(LaboratoryMethod::class, $key)) !== null) {
                return $before;
            }
            $published = ($values['analytical_method_id'] ?? null) === null ? null : AnalyticalMethod::query()->findOrFail($values['analytical_method_id']);
            $head = ['analytical_method_id' => $published?->id, 'kind' => $published?->kind ?? $values['kind'] ?? 'measurement', 'code' => $values['code'] ?? $published?->method_code, 'name' => $values['name'] ?? $published?->name];
            $head['code'] !== null && $head['name'] !== null || throw ValidationException::withMessages(['code' => ['An in-house method needs a code and a title.']]);
            LaboratoryMethod::query()->where('laboratory_id', $l->id)->where('code', $head['code'])->doesntExist() || throw ValidationException::withMessages(['code' => ['This laboratory has a method with this code already.']]);
            $method = LaboratoryMethod::query()->create([...$head, 'laboratory_id' => $l->id, 'created_by' => $actor->id, 'request_key' => $key]);
            $content = array_intersect_key($values, array_flip(self::CONTENT));
            $content['technique'] ??= $published?->technique;
            $this->version($method, $l, 1, $content, $values['instrument_ids'] ?? [], $actor, null, "{$key}:1");
            $this->work->log('laboratory_method_added', "Added the method {$method->code} to {$l->name}", $method, null, $head);

            return $method;
        });
    }

    /** A change of an approved method: it starts as a copy. */
    public function next(User $actor, LaboratoryMethod $method, string $reason, string $key): LaboratoryMethodVersion
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->work->in($method->laboratory_id, function (Laboratory $l) use ($actor, $method, $reason, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(LaboratoryMethodVersion::class, $key)) !== null) {
                return $before;
            }
            $method->versions()->whereIn('state', [State::Draft, State::InReview])->doesntExist() || throw new ApiException('There is a draft of this method already. Finish that one first.', 409, errorCode: 'draft_exists');
            $last = $method->versions()->with('performances')->orderByDesc('number')->firstOrFail();
            $new = $this->version($method, $l, $last->number + 1, $last->only(self::CONTENT), $last->instruments()->pluck('instruments.id')->all(), $actor, $reason, $key);
            foreach ($last->performances as $p) {
                $new->performances()->create($p->only(array_diff($p->getFillable(), ['laboratory_method_version_id'])));
            }
            $this->work->log('laboratory_method_version_added', "Started version {$new->number} of {$method->code} in {$l->name}", $method, null, ['number' => $new->number], $reason);

            return $new;
        });
    }

    /** @param  array<string, mixed>  $content  @param  list<int>  $instruments */
    private function version(LaboratoryMethod $method, Laboratory $l, int $number, array $content, array $instruments, User $actor, ?string $reason, string $key): LaboratoryMethodVersion
    {
        $v = (new LaboratoryMethodVersion)->fill(['metal_ids' => [], 'sample_types' => [], ...$content, 'laboratory_id' => $l->id, 'laboratory_method_id' => $method->id, 'number' => $number, 'reason' => $reason, 'created_by' => $actor->id, 'request_key' => $key]);
        $this->check($method, $v);
        $v->save();
        $this->instruments($v, $l, $instruments);
        $this->work->changed($v, $l->id, null, State::Draft, $reason, $actor);
        $this->note($v, 'draft');

        return $v->refresh();
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, LaboratoryMethodVersion $version, array $values, int $opened): LaboratoryMethodVersion
    {
        return $this->change($version, function (LaboratoryMethodVersion $v, Laboratory $l) use ($actor, $values, $opened) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            $v->requireVersion($opened);
            self::requireDraft($v);
            $v->fill(array_intersect_key($values, array_flip(self::CONTENT)));
            $this->check($v->method, $v);
            $this->work->save($v, [], 'laboratory_method_changed', "Changed version {$v->number} of {$v->method->code}") || $v->forceFill(['version' => $v->version + 1])->save();
            isset($values['instrument_ids']) && $this->instruments($v, $l, $values['instrument_ids']);
            // Numbers of a metal or sample type that the method does not have any more.
            $v->performances()->where(fn ($q) => $q->whereNotIn('heavy_metal_id', $v->metal_ids)->orWhereNotIn('sample_type', $v->sample_types))->get()->each->delete();
            $this->note($v, 'updated');

            return $v;
        });
    }

    private static function requireDraft(LaboratoryMethodVersion $v): void
    {
        $v->state === State::Draft || throw new ApiException($v->state === State::InReview ? 'This version is being reviewed. It has to be sent back before it can be changed.' : 'This version is locked. Start a new version to change the method.', 409, errorCode: 'version_locked');
    }

    /** Chromium VI needs a method made for it: one that measures total chromium never counts for it. */
    private function check(LaboratoryMethod $method, LaboratoryMethodVersion $v): void
    {
        $six = HeavyMetal::query()->where('symbol', HeavyMetal::CHROMIUM_VI)->whereKey($v->metal_ids)->value('id');
        if ($six === null) {
            return;
        }
        $listed = $method->analytical_method_id === null ? null : MethodAnalyte::query()->where('analytical_method_id', $method->analytical_method_id)->pluck('heavy_metal_id')->all();
        $listed === null || in_array($six, $listed, true) || throw ValidationException::withMessages(['metal_ids' => ["{$method->published->method_code} is not a method for chromium VI. A method for total chromium cannot be used for it."]]);
        $v->metal_ids === [$six] || throw ValidationException::withMessages(['metal_ids' => ['A method for chromium VI is made for it alone. Add another method for the other metals.']]);
    }

    /** @param  list<int>  $ids */
    private function instruments(LaboratoryMethodVersion $v, Laboratory $l, array $ids): void
    {
        $l->instruments()->whereKey($ids)->where('operational_status', '!=', 'retired')->count() === count(array_unique($ids)) || throw ValidationException::withMessages(['instrument_ids' => ['Choose instruments of this laboratory that are not retired.']]);
        $v->instruments()->detach();
        foreach (array_unique($ids) as $id) {
            (new \App\Models\MethodVersionInstrument)->fill(['laboratory_method_version_id' => $v->id, 'instrument_id' => $id])->save();
        }
    }

    /**
     * What the laboratory found out itself. All rows at once, while it is a draft.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function performance(User $actor, LaboratoryMethodVersion $version, array $rows, int $opened): LaboratoryMethodVersion
    {
        return $this->change($version, function (LaboratoryMethodVersion $v, Laboratory $l) use ($actor, $rows, $opened) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            $v->requireVersion($opened);
            self::requireDraft($v);
            $used = $v->instruments()->pluck('instruments.id')->all();
            $errors = $seen = [];
            foreach ($rows as $n => $row) {
                foreach ($this->wrong($v, $row, $used) as $field => $text) {
                    $errors["rows.{$n}.{$field}"] = [$text];
                }
                $one = "{$row['heavy_metal_id']}|{$row['sample_type']}|".($row['instrument_id'] ?? '');
                isset($seen[$one]) && $errors["rows.{$n}.heavy_metal_id"] = ['This metal, sample type and instrument is there twice.'];
                $seen[$one] = true;
            }
            $errors === [] || throw ValidationException::withMessages($errors);
            $v->performances()->get()->each->delete();
            foreach ($rows as $row) {
                $v->performances()->create([...$row, 'entered_by' => $actor->id]);
            }
            $v->forceFill(['version' => $v->version + 1])->save();
            $this->work->log('method_performance_changed', "Entered the performance of version {$v->number} of {$v->method->code}", $v->method, null, ['rows' => count($rows)]);
            $this->note($v, 'performance');

            return $v;
        });
    }

    /** @param  array<string, mixed>  $row  @param  list<int>  $instruments  @return array<string, string> */
    private function wrong(LaboratoryMethodVersion $v, array $row, array $instruments): array
    {
        $type = SampleType::from($row['sample_type']);
        $n = fn (string $key) => ($row[$key] ?? null) === null ? null : BigDecimal::of((string) $row[$key]);
        [$lod, $loq, $min, $max] = [$n('detection_limit'), $n('quantification_limit'), $n('range_min'), $n('range_max')];

        return array_filter([
            'heavy_metal_id' => in_array((int) $row['heavy_metal_id'], $v->metal_ids, true) ? null : 'This metal is not in the method.',
            'sample_type' => in_array($type->value, $v->sample_types, true) ? null : 'This sample type is not in the method.',
            'instrument_id' => ($row['instrument_id'] ?? null) === null || in_array((int) $row['instrument_id'], $instruments, true) ? null : 'This instrument is not one of the method.',
            'unit' => ConcentrationUnit::from($row['unit'])->isWater() === $type->isWater() ? null : 'This unit does not fit the sample type.',
            'basis' => $type->isWater() ? (($row['basis'] ?? null) === null ? null : 'Water has no dry or wet weight.') : (($row['basis'] ?? null) === null ? 'Say whether it is for dry or wet weight.' : null),
            'detection_limit' => $lod !== null && $loq !== null && $lod->isGreaterThan($loq) ? 'The detection limit is above the quantification limit.' : null,
            'range_max' => $min !== null && $max !== null && ! $min->isLessThan($max) ? 'The end of the range is not above its start.' : null,
            'quantification_limit' => $lod === null && $loq === null && $min === null && $max === null && ! isset($row['recovery_percent']) && ! isset($row['precision_percent']) && ! isset($row['uncertainty_percent']) ? 'Enter at least one value, or remove the row.' : null,
        ]);
    }

    public function submit(User $actor, LaboratoryMethodVersion $version, int $opened): LaboratoryMethodVersion
    {
        return $this->change($version, function (LaboratoryMethodVersion $v, Laboratory $l) use ($actor, $opened) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if ($v->state === State::InReview && $v->submitted_by === $actor->id) {
                return $v;
            }
            $v->requireVersion($opened);
            $v->state !== State::Draft || ($v->metal_ids !== [] && $v->sample_types !== []) || throw ValidationException::withMessages(['metal_ids' => ['Choose the metals and sample types first.']]);
            $v->state === State::Draft && $v->forceFill(['submitted_by' => $actor->id, 'submitted_at' => now(), 'returned_reason' => null]);
            $this->move($v, State::InReview, null, $actor);

            return $v;
        });
    }

    public function approve(User $actor, LaboratoryMethodVersion $version, int $opened): LaboratoryMethodVersion
    {
        return $this->change($version, function (LaboratoryMethodVersion $v, Laboratory $l) use ($actor, $opened) {
            LaboratoryAccess::for($actor)->reviews($l->id) || LaboratoryAccess::refuse('Only managers and quality people of this laboratory can approve a method.');
            if ($v->state === State::Approved && $v->approved_by === $actor->id) {
                return $v; // pressed twice
            }
            ! in_array($actor->id, [$v->created_by, $v->submitted_by], true) || throw new ApiException('Another person has to approve a method that you wrote or submitted.', 403, errorCode: 'own_version');
            $v->requireVersion($opened);
            if ($v->state === State::InReview) {
                // First the old one: there is never more than one approved version.
                foreach ($v->method->versions()->where('state', State::Approved)->lockForUpdate()->get() as $old) {
                    $old->forceFill(['replaced_at' => now()]);
                    $this->move($old, State::Replaced, "Version {$v->number} was approved.", $actor);
                }
                $v->forceFill(['approved_by' => $actor->id, 'approved_at' => now()]);
            }
            $this->move($v, State::Approved, null, $actor);

            return $v;
        });
    }

    public function sendBack(User $actor, LaboratoryMethodVersion $version, string $reason, int $opened): LaboratoryMethodVersion
    {
        return $this->change($version, function (LaboratoryMethodVersion $v, Laboratory $l) use ($actor, $reason, $opened) {
            LaboratoryAccess::for($actor)->reviews($l->id) || LaboratoryAccess::refuse('Only managers and quality people of this laboratory can send a method back.');
            $v->requireVersion($opened);
            $v->state === State::InReview && $v->forceFill(['returned_reason' => $reason]);
            $this->move($v, State::Draft, $reason, $actor);

            return $v;
        });
    }

    private function move(LaboratoryMethodVersion $v, State $to, ?string $reason, User $actor): void
    {
        $from = $v->state;
        $this->work->move($v, $v->laboratory_id, 'state', $to, $reason, $actor);
        $this->work->log('laboratory_method_state_changed', "{$v->method->code} version {$v->number}: {$from->label()} to {$to->label()}", $v->method, ['state' => $from->value], ['state' => $to->value], $reason);
        $this->note($v, 'state');
    }

    /** @template T  @param  Closure(LaboratoryMethodVersion, Laboratory): T  $do  @return T */
    private function change(LaboratoryMethodVersion $version, Closure $do): mixed
    {
        return $this->work->in($version->laboratory_id, fn (Laboratory $l) => $do(LaboratoryMethodVersion::query()->lockForUpdate()->with('method')->findOrFail($version->id), $l));
    }

    private function note(LaboratoryMethodVersion $v, string $type): void
    {
        $this->work->live->note($v->laboratory_id, 'method', $v->laboratory_method_id, $type);
    }

    public static function number(?string $value): ?string
    {
        return $value === null ? null : UnitConverter::text($value);
    }
}
