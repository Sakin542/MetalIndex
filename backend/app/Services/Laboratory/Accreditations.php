<?php

namespace App\Services\Laboratory;

use App\Enums\AccreditationState as State;
use App\Exceptions\ApiException;
use App\Models\Accreditation;
use App\Models\AccreditationBody;
use App\Models\AccreditationCheck;
use App\Models\AccreditationScopeLine;
use App\Models\AnalyticalMethod;
use App\Models\Laboratory;
use App\Models\LaboratoryMethod;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Certificates, what they cover and what people found on the official pages. Accreditation
 * belongs to one line of the scope, never to the whole laboratory. Nothing is asked from
 * another website here.
 */
class Accreditations
{
    public function __construct(private readonly LaboratoryWork $work, private readonly OrganizationSettingsService $settings) {}

    /** @param  array<string, mixed>  $values  "checked": whether the person looked at the source today */
    public function body(User $actor, ?AccreditationBody $body, array $values, ?int $version = null): AccreditationBody
    {
        Methods::mayCatalogue($actor) || LaboratoryAccess::refuse('Only managers and quality people of a laboratory can change accreditation bodies.');

        return DB::transaction(function () use ($actor, $body, $values, $version) {
            $b = $body === null ? (new AccreditationBody)->fill(['created_by' => $actor->id]) : AccreditationBody::query()->lockForUpdate()->findOrFail($body->id);
            $version === null || $b->requireVersion($version);
            AccreditationBody::query()->where('name', $values['name'])->whereKeyNot($b->id ?? 0)->doesntExist() || throw ValidationException::withMessages(['name' => ['This body is in the list already.']]);
            ($values['checked'] ?? false) && $values = [...$values, 'checked_on' => now()->toDateString(), 'checked_by' => $actor->id];
            unset($values['checked']);
            $this->work->save($b, $values, 'accreditation_body_saved', "Saved the accreditation body {$values['name']}");
            $this->work->live->note(null, 'accreditation', null, 'body');

            return $b;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function create(User $actor, Laboratory $laboratory, array $values, string $key): Accreditation
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values, $key) {
            LaboratoryAccess::for($actor)->reviews($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(Accreditation::class, $key)) !== null) {
                return $before;
            }
            $this->once($l, $values);
            $a = Accreditation::query()->create([...$values, 'laboratory_id' => $l->id, 'created_by' => $actor->id, 'request_key' => $key])->refresh();
            $this->work->log('accreditation_added', "Added a certificate to {$l->name}", $a, null, $a->only(['standard', 'certificate_number']));
            $this->note($a, 'added');

            return $a;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, Accreditation $accreditation, array $values, int $version): Accreditation
    {
        return $this->change($actor, $accreditation, function (Accreditation $a, Laboratory $l) use ($values, $version) {
            $a->requireVersion($version);
            $this->once($l, [...$a->only(['accreditation_body_id', 'certificate_number']), ...$values], $a->id);
            $this->work->save($a, $values, 'accreditation_changed', "Changed a certificate of {$l->name}");

            return $a;
        });
    }

    /** @param  array<string, mixed>  $v */
    private function once(Laboratory $l, array $v, ?int $except = null): void
    {
        AccreditationBody::query()->whereKey($v['accreditation_body_id'])->exists() || throw ValidationException::withMessages(['accreditation_body_id' => ['Choose an accreditation body.']]);
        $l->accreditations()->where('accreditation_body_id', $v['accreditation_body_id'])->where('certificate_number', $v['certificate_number'])->when($except !== null, fn ($q) => $q->whereKeyNot($except))->doesntExist()
            || throw ValidationException::withMessages(['certificate_number' => ['This certificate is here already.']]);
    }

    /** @param  array<string, mixed>  $values  metal, sample type, and the published or the in-house method */
    public function addLine(User $actor, Accreditation $accreditation, array $values): AccreditationScopeLine
    {
        return $this->change($actor, $accreditation, function (Accreditation $a, Laboratory $l) use ($actor, $values) {
            isset($values['analytical_method_id']) !== isset($values['laboratory_method_id']) || throw ValidationException::withMessages(['analytical_method_id' => ['Choose the published method, or the in-house method, of the scope document.']]);
            isset($values['analytical_method_id']) && ! AnalyticalMethod::query()->whereKey($values['analytical_method_id'])->exists() && throw ValidationException::withMessages(['analytical_method_id' => ['Choose a method.']]);
            isset($values['laboratory_method_id']) && ! LaboratoryMethod::query()->where('laboratory_id', $l->id)->whereKey($values['laboratory_method_id'])->exists() && throw ValidationException::withMessages(['laboratory_method_id' => ['Choose a method of this laboratory.']]);
            $same = $a->lines()->where('heavy_metal_id', $values['heavy_metal_id'])->where('sample_type', $values['sample_type'])->where('analytical_method_id', $values['analytical_method_id'] ?? null)->where('laboratory_method_id', $values['laboratory_method_id'] ?? null)->whereNull('until_on')->first();
            if ($same !== null) {
                return $same;
            }
            $line = $a->lines()->create([...$values, 'entered_by' => $actor->id]);
            $this->work->log('accreditation_scope_added', "Added a line to the scope of a certificate of {$l->name}", $a, null, $line->only(['heavy_metal_id', 'sample_type', 'analytical_method_id', 'laboratory_method_id', 'wording']));

            return $line;
        });
    }

    /** It is not deleted: what was true on the day of an old test stays. */
    public function endLine(User $actor, Accreditation $accreditation, int $line, string $until): AccreditationScopeLine
    {
        return $this->change($actor, $accreditation, function (Accreditation $a, Laboratory $l) use ($line, $until) {
            $row = $a->lines()->lockForUpdate()->findOrFail($line);
            $row->fill(['until_on' => $until])->save();
            $this->work->log('accreditation_scope_ended', "Ended a line of the scope of a certificate of {$l->name}", $a, null, ['line' => $row->id, 'until_on' => $until]);

            return $row;
        });
    }

    /** What a person saw on the official page. MetalIndex never looks there itself. @param  array<string, mixed>  $values */
    public function check(User $actor, Accreditation $accreditation, array $values, string $key): AccreditationCheck
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($actor, $accreditation, function (Accreditation $a, Laboratory $l) use ($actor, $values, $key) {
            if (($before = LaboratoryWork::repeated(AccreditationCheck::class, $key)) !== null) {
                return $before;
            }
            $values['checked_on'] <= $l->today() || throw ValidationException::withMessages(['checked_on' => ['This day has not come yet.']]);
            $row = $a->checks()->create([...$values, 'effective_on' => $values['effective_on'] ?? $values['checked_on'], 'checked_by' => $actor->id, 'request_key' => $key]);
            $this->work->log('accreditation_checked', "Checked a certificate of {$l->name} on the page of the accreditation body: {$row->result}", $a, null, ['result' => $row->result, 'checked_on' => $values['checked_on'], 'effective_on' => $row->effective_on->toDateString()]);

            return $row;
        });
    }

    /** @param  \Closure(Accreditation, Laboratory): mixed  $do */
    private function change(User $actor, Accreditation $accreditation, \Closure $do): mixed
    {
        return $this->work->in($accreditation->laboratory_id, function (Laboratory $l) use ($actor, $accreditation, $do) {
            LaboratoryAccess::for($actor)->reviews($l->id) || LaboratoryAccess::refuse('Only managers and quality people of this laboratory can change its accreditation.');
            $a = Accreditation::query()->lockForUpdate()->findOrFail($accreditation->id);
            $done = $do($a, $l);
            $this->note($a, 'changed');

            return $done;
        });
    }

    private function note(Accreditation $a, string $type): void
    {
        $this->work->live->note($a->laboratory_id, 'accreditation', $a->id, $type);
    }

    /** What held on this day where the laboratory is. Worked out from the dates each time, so nothing has to run for it. */
    public function state(Accreditation $a, string $day): State
    {
        $checks = $a->checks->sortBy([['effective_on', 'asc'], ['id', 'asc']]);
        // Before the first check: what was found valid later was valid since the certificate was issued.
        $check = $checks->last(fn (AccreditationCheck $c) => $c->effective_on->toDateString() <= $day) ?? ($checks->first()?->result === 'valid' ? $checks->first() : null);
        $ends = $a->expires_on?->toDateString();

        return match (true) {
            $check?->result === 'withdrawn' => State::Withdrawn, $check?->result === 'suspended' => State::Suspended,
            $ends !== null && $ends < $day => State::Expired,
            $check === null || $check->result === 'not_found' || ($a->issued_on !== null && $a->issued_on->toDateString() > $day) => State::NotChecked,
            $ends !== null && $ends <= Carbon::parse($day)->addDays($this->setting('accreditation_warning_days'))->toDateString() => State::EndsSoon,
            default => State::Valid,
        };
    }

    /**
     * Whether this test was accredited on this day: metal or form, sample type, method and date
     * all have to match one line. state: accredited, not_in_scope or not_checked.
     *
     * @param  Collection<int, Accreditation>  $all  Of one laboratory, with body, lines and checks
     * @return array<string, mixed>
     */
    public function answer(Collection $all, int $metal, string $sampleType, LaboratoryMethod $method, ?string $day): array
    {
        $found = null;
        foreach ($day === null ? [] : $all as $a) {
            $line = $a->lines->first(fn (AccreditationScopeLine $s) => $s->heavy_metal_id === $metal && $s->sample_type->value === $sampleType
                && ($method->analytical_method_id !== null && $s->analytical_method_id === $method->analytical_method_id || $s->laboratory_method_id === $method->id)
                && ($s->from_on === null || $s->from_on->toDateString() <= $day) && ($s->until_on === null || $s->until_on->toDateString() >= $day));
            if ($line === null) {
                continue;
            }
            $state = $this->state($a, $day);
            $answer = ['state' => match ($state) {
                State::Valid, State::EndsSoon => 'accredited', State::NotChecked => 'not_checked', default => 'not_in_scope',
            }, 'certificate_state' => $state->value, 'accreditation_id' => $a->id, 'body' => $a->body->name, 'standard' => $a->standard, 'certificate_number' => $a->certificate_number, 'scope_line_id' => $line->id, 'checked_on' => $a->checks->max('checked_on')?->toDateString()];
            if ($answer['state'] === 'accredited') {
                return $answer;
            }
            $found ??= $answer;
        }

        // Nobody entered a certificate, or no day to ask about: that says nothing about the laboratory.
        return $found ?? ['state' => $all->isEmpty() || $day === null ? 'not_checked' : 'not_in_scope', 'certificate_state' => null];
    }

    /** Ready for answer(), of several laboratories at once. @param  iterable<int>  $laboratories  @return Collection<int, Collection<int, Accreditation>> */
    public function of(iterable $laboratories): Collection
    {
        return Accreditation::query()->whereIn('laboratory_id', collect($laboratories))->with(['body', 'lines', 'checks'])->orderBy('id')->get()->groupBy('laboratory_id');
    }

    public function recheckOn(Accreditation $a): ?string
    {
        return $a->checks->max('checked_on')?->copy()->addDays($this->setting('accreditation_recheck_days'))->toDateString();
    }

    private function setting(string $key): int
    {
        return (int) ($this->all ??= $this->settings->all(TenantContext::current()->organization()))[$key];
    }

    /** @var array<string, mixed>|null */
    private ?array $all = null;
}
