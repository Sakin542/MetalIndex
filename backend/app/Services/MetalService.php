<?php

namespace App\Services;

use App\Enums\MetalField;
use App\Enums\MetalState;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\MetalValue;
use App\Models\Organization;
use App\Models\OrganizationMetal;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Metals\MetalRecorder;
use App\Services\Metals\MetalUsage;
use App\Support\Metals\PeriodicTable;
use App\Support\Metals\StandardMetals;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Everything that happens to a metal: of an organization inside one, of the standard list
 * outside. Who may do it is asked again with the record locked, and a form that was opened
 * before somebody else saved is refused.
 */
class MetalService
{
    private const IDENTITY = ['symbol', 'atomic_number', 'parent_id'];

    public function __construct(private readonly MetalRecorder $recorder, private readonly MetalUsage $usage, private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>  $data  SaveMetalRequest */
    public function create(User $actor, array $data): HeavyMetal
    {
        return $this->locked($data, null, function () use ($actor, $data) {
            $metal = new HeavyMetal;
            $metal->state = MetalState::from($data['state'] ?? MetalState::Active->value);
            Gate::forUser($actor)->authorize($metal->state === MetalState::Draft ? 'propose' : 'create', HeavyMetal::class);
            $metal->fill($this->columns($data));
            $this->refuseDuplicates($metal, $this->cas($data), $data['confirm_similar'] ?? false);
            $metal->created_by = $metal->updated_by = $actor->getKey();
            $this->recorder->save($metal, $this->values($metal, $data['values'] ?? []), 'created', $data['reason'], $actor);
            $this->log($metal, 'metal_created', ($metal->state === MetalState::Draft ? 'Proposed' : 'Added')." the metal {$metal->name} ({$metal->symbol})", $actor, $data['reason']);

            return $metal;
        });
    }

    /** All details as they should be from now on. @param  array<string, mixed>  $data */
    public function update(User $actor, HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->change($actor, $metal, 'update', $data, function (HeavyMetal $metal) use ($actor, $data) {
            $metal->state === MetalState::Archived && throw new ApiException('This metal is archived. Restore it before you change it.', 409, errorCode: 'metal_archived');
            $metal->fill($this->columns($data));
            // MySQL gives the keys of JSON back in its own order; that is not a change.
            $metal->default_units == $metal->getOriginal('default_units') && $metal->default_units = $metal->getOriginal('default_units');
            $metal->isStandard() && $metal->isDirty('default_units') && Gate::forUser($actor)->authorize('units.manage');
            $metal->isDirty(self::IDENTITY) && $this->refuseNewIdentity($metal);
            $this->refuseDuplicates($metal, $this->cas($data), $data['confirm_similar'] ?? false);
            $metal->updated_by = $actor->getKey();
            $sourcesBefore = $metal->values()->get()->map(fn (MetalValue $v) => [$v->key(), $v->source_name, $v->source_url, $v->source_version])->all();
            // What was confirmed was the old content.
            $confirmed = $metal->only(['verified_by', 'verified_at']);
            $metal->verified_by = $metal->verified_at = null;
            if (! $this->hasChanges($metal, $values = $this->values($metal, $data['values'] ?? []))) {
                return $metal->forceFill($confirmed)->refresh();
            }
            $this->recorder->save($metal, $values, 'updated', $data['reason'], $actor);
            $sources = $metal->values()->get()->map(fn (MetalValue $v) => [$v->key(), $v->source_name, $v->source_url, $v->source_version])->all();
            $this->log($metal, $sources === $sourcesBefore ? 'metal_updated' : 'metal_sources_changed', "Changed the metal {$metal->name} ({$metal->symbol})", $actor, $data['reason']);

            return $metal;
        });
    }

    /** A draft becomes a metal that can be chosen. @param  array<string, mixed>  $data */
    public function accept(User $actor, HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->move($actor, $metal, 'accept', $data, MetalState::Draft, MetalState::Active, 'accepted', 'Accepted the draft');
    }

    /** @param  array<string, mixed>  $data */
    public function verify(User $actor, HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->change($actor, $metal, 'verify', $data, function (HeavyMetal $metal) use ($actor, $data) {
            $metal->state === MetalState::Active || throw new ApiException('Only an active metal can be confirmed.', 409, errorCode: 'metal_state');
            $metal->verified_at === null || throw new ApiException('This metal is confirmed already.', 409, errorCode: 'metal_state');
            $open = $metal->values()->get()->whereNull('source_name')->map(fn (MetalValue $v) => $v->field->label())->unique()->values()->all();
            $open === [] || throw new ApiException('These values have no source: '.implode(', ', $open).'. Add one, or remove the value.', 409, errorCode: 'metal_unsourced');
            $metal->forceFill(['verified_by' => $actor->getKey(), 'verified_at' => now()]);
            $this->recorder->save($metal, null, 'verified', $data['reason'] ?? null, $actor);
            $this->log($metal, 'metal_verified', "Confirmed the metal {$metal->name} ({$metal->symbol}) for the organization", $actor, $data['reason'] ?? null);

            return $metal;
        });
    }

    /** Not for anything new; what was recorded with it stays as it is. @param  array<string, mixed>  $data */
    public function archive(User $actor, HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->move($actor, $metal, 'archive', $data, null, MetalState::Archived, 'archived', 'Archived the metal');
    }

    /** @param  array<string, mixed>  $data */
    public function restore(User $actor, HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->move($actor, $metal, 'restore', $data, MetalState::Archived, MetalState::Active, 'restored', 'Restored the metal');
    }

    /** Only a metal of an organization that nothing names yet. @param  array<string, mixed>  $data */
    public function delete(User $actor, HeavyMetal $metal, array $data): void
    {
        $metal->isStandard() && throw new ApiException('A standard metal cannot be deleted. Archive it when it should not be chosen any more.', 409, errorCode: 'standard_metal');
        $this->change($actor, $metal, 'delete', $data, function (HeavyMetal $metal) use ($actor, $data) {
            $uses = $this->usage->keeps($metal);
            $uses === [] || throw new HttpResponseException(ApiResponse::error("{$metal->name} is in use, so it can only be archived.", 409, code: 'metal_in_use', data: ['uses' => $uses]));
            OrganizationMetal::query()->where('heavy_metal_id', $metal->id)->get()->each->delete();
            $metal->setAttribute('deleted_at', now());
            $this->recorder->save($metal, null, 'deleted', $data['reason'] ?? null, $actor);
            $this->log($metal, 'metal_deleted', "Deleted the unused metal {$metal->name} ({$metal->symbol})", $actor, $data['reason'] ?? null);

            return $metal;
        });
    }

    /** @param  array<string, mixed>  $data */
    private function move(User $actor, HeavyMetal $metal, string $ability, array $data, ?MetalState $from, MetalState $to, string $action, string $words): HeavyMetal
    {
        return $this->change($actor, $metal, $ability, $data, function (HeavyMetal $metal) use ($actor, $data, $from, $to, $action, $words) {
            ($from === null ? $metal->state !== $to : $metal->state === $from)
                || throw new ApiException('This metal is '.strtolower($metal->state->label()).' now, so this is not possible.', 409, errorCode: 'metal_state');
            // An archived metal gave its symbol free: somebody may have taken it.
            $metal->state === MetalState::Archived && $this->refuseDuplicates($metal, $metal->cas_number, true);
            $metal->state = $to;
            $this->recorder->save($metal, null, $action, $data['reason'] ?? null, $actor);
            $this->log($metal, "metal_{$action}", "{$words} {$metal->name} ({$metal->symbol})", $actor, $data['reason'] ?? null);

            return $metal;
        });
    }

    /** @param  Closure(HeavyMetal): HeavyMetal  $work */
    private function change(User $actor, HeavyMetal $metal, string $ability, array $data, Closure $work): HeavyMetal
    {
        return $this->locked($data, $metal, function () use ($actor, $metal, $ability, $data, $work) {
            $fresh = HeavyMetal::query()->lockForUpdate()->findOrFail($metal->getKey());
            Gate::forUser($actor)->authorize($ability, $fresh);
            $fresh->requireVersion((int) $data['version']);

            return $work($fresh);
        });
    }

    /**
     * One change to the metals of an organization after the other, so two people who add the
     * same one at the same moment get one metal. The unique keys of the table are the safety net.
     */
    private function locked(array $data, ?HeavyMetal $metal, Closure $work): HeavyMetal
    {
        try {
            return DB::transaction(function () use ($work) {
                $organization = TenantContext::current()->id();
                $organization === null ? HeavyMetal::query()->orderBy('id')->lockForUpdate()->first(['id']) : Organization::query()->lockForUpdate()->findOrFail($organization);

                return $work();
            });
        } catch (UniqueConstraintViolationException) {
            $wanted = (new HeavyMetal)->forceFill([...($metal?->getAttributes() ?? []), ...(isset($data['symbol']) ? $this->columns($data) : [])]);
            $this->refuseDuplicates($wanted, isset($data['symbol']) ? $this->cas($data) : $metal?->cas_number, true);
            throw new ApiException('Somebody else added the same metal at this moment. Load the list again.', 409, errorCode: 'metal_exists');
        }
    }

    /** @return array<string, mixed> */
    private function columns(array $data): array
    {
        $form = ($data['parent_id'] ?? null) !== null;

        return [
            'symbol' => $data['symbol'], 'name' => $data['name'], 'name_bn' => $data['name_bn'] ?? null, 'type' => $data['type'], 'parent_id' => $form ? (int) $data['parent_id'] : null,
            'atomic_number' => $form ? null : (int) $data['atomic_number'], 'default_units' => $data['default_units'], 'chemical_group' => $data['chemical_group'] ?? null,
        ];
    }

    private function cas(array $data): ?string
    {
        return collect($data['values'] ?? [])->firstWhere('field', MetalField::CasNumber->value)['value'] ?? null;
    }

    /** A value keeps the day it was checked while it and its source are the same. @return list<array<string, mixed>> */
    private function values(HeavyMetal $metal, array $values): array
    {
        $old = $metal->exists ? $metal->values()->get()->keyBy->key() : collect();
        $same = ['value', 'note', 'source_name', 'source_url', 'source_version'];

        return array_map(function (array $value) use ($old, $same) {
            $value = [...array_fill_keys(MetalValue::PARTS, null), ...array_intersect_key($value, array_flip([...MetalValue::PARTS, 'checked_again']))];
            $value['subject'] = (string) $value['subject'];
            $before = $old->get(rtrim("{$value['field']}: {$value['subject']}", ': '));
            $keep = $before !== null && ! ($value['checked_again'] ?? false) && collect($same)->every(fn (string $part) => $before->{$part} === $value[$part]);

            return [...$value, 'checked_on' => $value['source_name'] === null ? null : ($keep ? $before->checked_on?->toDateString() : today()->toDateString())];
        }, $values);
    }

    /** @param  list<array<string, mixed>>  $values */
    private function hasChanges(HeavyMetal $metal, array $values): bool
    {
        $parts = fn (array $v) => [...array_replace(array_fill_keys(MetalValue::PARTS, null), array_intersect_key($v, array_flip(MetalValue::PARTS))), 'unit' => null];
        $sort = fn (Collection $rows) => $rows->map($parts)->sortBy(fn (array $v) => "{$v['field']}: {$v['subject']}")->values()->all();

        return $metal->isDirty([...self::IDENTITY, 'name', 'name_bn', 'type', 'default_units', 'chemical_group'])
            || $sort(collect($values)) !== $sort($metal->values()->get()->map->parts()->where('field', '!=', MetalField::AtomicNumber->value));
    }

    private function refuseNewIdentity(HeavyMetal $metal): void
    {
        $uses = $metal->isStandard() ? (in_array($metal->getOriginal('symbol'), array_column(StandardMetals::all(), 'symbol'), true) || AcrossOrganizations::usesMetal($metal) ? ['records'] : []) : $this->usage->keeps($metal);
        $uses === [] || throw new HttpResponseException(ApiResponse::error(
            'This metal is used already, so its symbol, element and parent stay. If they are wrong, archive it and add the right one.', 409, code: 'metal_locked', data: ['uses' => $uses],
        ));
    }

    /** The same metal is refused; one with a similar name only until the person says that it is another one. */
    private function refuseDuplicates(HeavyMetal $metal, ?string $cas, bool $confirmed): void
    {
        $others = HeavyMetal::query()->whereKeyNot($metal->getKey() ?? 0)->where(fn ($q) => $q->whereNull('organization_id')->orWhere('state', '!=', MetalState::Archived))->get([...HeavyMetal::BRIEF, 'name_bn', 'atomic_number', 'cas_number']);
        $same = fn (HeavyMetal $o) => array_keys(array_filter([
            'symbol' => strcasecmp($o->symbol, $metal->symbol) === 0, 'name' => mb_strtolower($o->name) === mb_strtolower($metal->name),
            'atomic number' => $metal->atomic_number !== null && $o->atomic_number === $metal->atomic_number, 'CAS number' => $cas !== null && $o->cas_number === $cas,
        ]));
        $row = fn (HeavyMetal $o, array $by) => [...$o->only(['id', 'symbol', 'name', 'name_bn']), 'is_standard' => $o->isStandard(), 'state' => $o->state->value, 'same' => $by];

        $found = $others->map(fn (HeavyMetal $o) => $row($o, $same($o)))->filter(fn (array $r) => $r['same'] !== [])->sortByDesc('is_standard')->values();
        if ($found->isNotEmpty()) {
            $first = $found[0];
            throw new HttpResponseException(ApiResponse::error(
                "{$first['name']} ({$first['symbol']}) is there already, with the same ".implode(' and ', $first['same']).'. '.($first['is_standard'] ? 'Use this standard metal.' : 'Use that one.'), 409, code: 'metal_exists', data: ['matches' => $found->all()],
            ));
        }
        // The real name of an element is never mistaken for that of another one: thorium and thulium.
        if ($confirmed || ($metal->parent_id === null && PeriodicTable::numberOfName($metal->name) === $metal->atomic_number)) {
            return;
        }
        $similar = $others->reject(fn (HeavyMetal $o) => $o->id === $metal->parent_id)->filter(fn (HeavyMetal $o) => self::looksLike($o->name, $metal->name))->map(fn (HeavyMetal $o) => $row($o, ['similar name']))->values();
        $similar->isEmpty() || throw new HttpResponseException(ApiResponse::error(
            "There is a metal with a similar name: {$similar[0]['name']} ({$similar[0]['symbol']}). Is this another one?", 409, code: 'metal_similar', data: ['matches' => $similar->all()],
        ));
    }

    private static function looksLike(string $a, string $b): bool
    {
        [$a, $b] = array_map(fn (string $name) => preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($name))), [$a, $b]);

        return min(strlen($a), strlen($b)) >= 5 && levenshtein($a, $b) <= 2;
    }

    private function log(HeavyMetal $metal, string $action, string $words, User $actor, ?string $reason): void
    {
        $version = $metal->versions()->first();
        $pick = fn (string $side) => array_map(fn (array $change) => is_array($change[$side]) ? ($change[$side]['value'] ?? json_encode($change[$side])) : $change[$side], $version->changes);
        $this->activity->log('metals', $action, $words, $metal, $pick('old') ?: null, $pick('new') ?: null, $reason, $actor);
    }
}
