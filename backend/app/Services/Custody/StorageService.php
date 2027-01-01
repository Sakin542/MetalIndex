<?php

namespace App\Services\Custody;

use App\Enums\CustodyProblemKind as Kind;
use App\Enums\StorageKind;
use App\Exceptions\ApiException;
use App\Models\SampleContainer;
use App\Models\StoragePlace;
use App\Models\TemperatureEntry;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Samples\HoldingTimes;
use App\Services\Tracking\TrackingLive;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Places where containers lie: setting them up, what fits into them, and temperatures that people read there. */
class StorageService
{
    public function __construct(private readonly Ledger $ledger, private readonly TrackingLive $live, private readonly HoldingTimes $holding, private readonly ActivityLogger $activity) {}

    /** Who may put something there, check it and read its temperature. */
    public static function works(CustodyAccess $access, StoragePlace $place): bool
    {
        return $access->access->may('samples.track') && ($place->laboratory_id === null ? $access->inAnyTeam() : $access->inLaboratory($place->laboratory_id));
    }

    /** Who may set places up: a laboratory its own, and the managers those of the organization. */
    public static function setsUp(CustodyAccess $access, ?int $laboratory): bool
    {
        return $access->access->may('storage.manage') && ($laboratory === null ? $access->access->may('custody.manage') && $access->inAnyTeam() : $access->inLaboratory($laboratory));
    }

    /** A place in use, on the same side as the containers. */
    public function placeFor(User $actor, int $id, ?int $laboratory): StoragePlace
    {
        $place = StoragePlace::query()->visibleTo($actor)->find($id) ?? throw ValidationException::withMessages(['storage_place_id' => ['This storage place does not exist.']]);
        $place->is_active || throw ValidationException::withMessages(['storage_place_id' => ["{$place->path} is not in use any more."]]);
        $place->laboratory_id === $laboratory || throw ValidationException::withMessages(['storage_place_id' => [$laboratory === null ? 'This place belongs to a laboratory. Send a transfer instead.' : 'This place does not belong to the laboratory that has the container.']]);

        return $place;
    }

    /**
     * Before a container goes in, with its project locked. The place is locked, so that two
     * people cannot both take the last position.
     *
     * @return array{StoragePlace, ?string} The place, and the warnings that were confirmed
     */
    public function admit(User $actor, SampleContainer $c, int $id, bool $confirmed): array
    {
        $place = $this->placeFor($actor, $id, $c->laboratory_id);
        StoragePlace::query()->whereKey($place->id)->lockForUpdate()->value('id');
        $c->storage_place_id === $place->id && throw ApiException::conflict("It is in {$place->path} already.");
        $warnings = $this->warnings($place, $c);
        $warnings === [] || $confirmed || throw new ApiException(implode(' ', $warnings), 409, ['warnings' => $warnings], errorCode: 'storage_warning');

        return [$place, $warnings === [] ? null : implode(' ', $warnings)];
    }

    /** @return list<string> */
    private function warnings(StoragePlace $place, SampleContainer $c): array
    {
        $inside = $place->capacity === null ? 0 : SampleContainer::query()->whereIn('storage_place_id', self::within($place))->count();
        [$min, $max] = self::range($place);
        $keep = $c->storage_temperature === null ? null : (float) $c->storage_temperature;
        $limit = $this->holding->rules($c->sample->sample_type, $c->sample->project_id)->whereNotNull('max_temperature')->min(fn ($rule) => (float) $rule->max_temperature);
        $frozen = $c->preservation_method === 'frozen';

        return array_values(array_filter([
            $place->capacity !== null && $inside >= $place->capacity ? "{$place->path} is full: {$inside} of {$place->capacity}." : null,
            $keep !== null && ($min !== null || $max !== null) && Receipts::outside($keep, $min, $max) ? "The container is kept at {$keep} °C, and this place has ".Receipts::words($min, $max).'.' : null,
            $limit !== null && $max !== null && (float) $max > $limit ? "The preservation rule asks for {$limit} °C at most, and this place has ".Receipts::words($min, $max).'.' : null,
            $frozen && $place->kind !== StorageKind::Freezer && ! self::above($place)->contains('kind', StorageKind::Freezer) && ($max === null || (float) $max > 0) ? 'The container is frozen, and this place is no freezer.' : null,
        ]));
    }

    /** The place and those it stands in, from the inside to the outside. @return Collection<int, StoragePlace> */
    public static function above(StoragePlace $place): Collection
    {
        $all = collect([$place]);
        while (($id = $all->last()->parent_id) !== null && $all->count() < 10) {
            $all->push(StoragePlace::query()->findOrFail($id));
        }

        return $all;
    }

    /** The place and everything in it. @return list<int> */
    public static function within(StoragePlace $place): array
    {
        $all = $next = [$place->id];
        while ($next !== []) {
            $all = [...$all, ...$next = StoragePlace::query()->whereIn('parent_id', $next)->pluck('id')->all()];
        }

        return array_values(array_unique($all));
    }

    /** Its own range, or that of the nearest place around it. @return array{?string, ?string} */
    public static function range(StoragePlace $place): array
    {
        $with = self::above($place)->first(fn (StoragePlace $p) => $p->temperature_min !== null || $p->temperature_max !== null);

        return [$with?->temperature_min, $with?->temperature_max];
    }

    /** @param  array<string, mixed>  $values  Columns of storage_places */
    public function save(User $actor, ?StoragePlace $place, array $values, ?int $version): StoragePlace
    {
        return DB::transaction(function () use ($actor, $place, $values, $version) {
            $place = $place === null ? new StoragePlace(['laboratory_id' => $values['laboratory_id'] ?? null]) : StoragePlace::query()->lockForUpdate()->findOrFail($place->id);
            self::setsUp(CustodyAccess::for($actor), $place->laboratory_id) || CustodyAccess::refuse($place->laboratory_id === null ? 'Only a Project Manager can set up storage places of the organization.' : 'Only people of this laboratory can set up its storage places.');
            $place->exists && $place->requireVersion((int) $version);
            $place->fill(array_diff_key($values, ['laboratory_id' => 0]));
            $fail = fn (string $field, string $why) => throw ValidationException::withMessages([$field => [$why]]);
            StoragePlace::query()->where('code', $place->code)->whereKeyNot($place->id)->doesntExist() || $fail('code', 'This code is used already.');
            $parent = $place->parent_id === null ? null : StoragePlace::query()->visibleTo($actor)->find($place->parent_id) ?? $fail('parent_id', 'This storage place does not exist.');
            $parent !== null && $parent->laboratory_id !== $place->laboratory_id && $fail('parent_id', 'Both places must belong to the same laboratory.');
            // A building has no place around it, and nothing stands in itself: the kinds go from the outside to the inside.
            $parent !== null && $parent->kind->depth() >= $place->kind->depth() && $fail('parent_id', "{$place->kind->label()} cannot stand in {$parent->kind->value}.");
            $place->exists && $place->children()->get()->contains(fn (StoragePlace $p) => $p->kind->depth() <= $place->kind->depth()) && $fail('kind', 'This does not fit the places in it.');
            $this->answers($place) || $fail('responsible_id', $place->laboratory_id === null ? 'Choose an active person who tracks samples.' : 'Choose an active person of this laboratory.');
            if ($place->exists && $place->isDirty('is_active') && ! $place->is_active) {
                SampleContainer::query()->whereIn('storage_place_id', self::within($place))->doesntExist() || $fail('is_active', 'There are containers in it. Move them first.');
                StoragePlace::query()->whereIn('id', array_diff(self::within($place), [$place->id]))->update(['is_active' => false]);
            }
            $place->is_active && $parent !== null && ! $parent->is_active && $fail('parent_id', "{$parent->path} is not in use any more.");
            $isNew = ! $place->exists;
            $this->path($place, $parent);
            $this->activity->log('samples', $isNew ? 'storage_place_added' : 'storage_place_changed', ($isNew ? 'Added' : 'Changed')." the storage place {$place->path}", $place);
            $this->live->note(null, 'storage', $place->id, $place->version);

            return $place;
        });
    }

    private function path(StoragePlace $place, ?StoragePlace $parent): void
    {
        $place->path = mb_substr(($parent === null ? '' : "{$parent->path} / ").$place->name, 0, 500);
        $moved = $place->isDirty('path');
        $place->save();
        $moved && $place->children()->get()->each(fn (StoragePlace $p) => $this->path($p, $place));
    }

    /** Whether the person can answer for it. */
    private function answers(StoragePlace $place): bool
    {
        $person = User::query()->find($place->responsible_id);

        return $person !== null && $person->isActive() && self::works(CustodyAccess::for($person), $place);
    }

    /** Typed in by a person. Outside the range the people of the samples hear of it at once. @param  array<string, mixed>  $values */
    public function temperature(User $actor, StoragePlace $place, array $values, string $key): TemperatureEntry
    {
        self::works(CustodyAccess::for($actor), $place) || CustodyAccess::refuse();
        $key = "{$actor->id}:{$key}";
        $before = TemperatureEntry::query()->where('request_key', $key)->first();
        if ($before !== null) {
            return $before; // sent twice
        }
        [$min, $max] = self::range($place);

        return $this->ledger->together(fn () => DB::transaction(function () use ($actor, $place, $values, $key, $min, $max) {
            $entry = TemperatureEntry::query()->create([...$values, 'storage_place_id' => $place->id, 'range_min' => $min, 'range_max' => $max, 'is_outside' => Receipts::outside($values['value'], $min, $max), 'user_id' => $actor->id, 'request_key' => $key]);
            $this->activity->log('samples', 'storage_temperature_added', "{$place->path}: ".(float) $entry->value.' °C', $place);
            $this->live->note(null, 'storage', $place->id, $entry->id + $place->version);
            if ($entry->is_outside) {
                $text = "{$place->path} had ".(float) $entry->value.' °C. Allowed: '.Receipts::words($min, $max).'.';
                $ids = $this->affected($place)->with('sample:id,organization_id,project_id')->get(['id', 'organization_id', 'sample_id'])->groupBy('sample.project_id')->sortKeys()->map->modelKeys();
                foreach ($ids as $project => $some) {
                    $this->ledger->run($actor, $project, function () use ($place, $entry, $text, $some, $actor) {
                        foreach ($this->ledger->lock($some) as $c) {
                            $this->ledger->problem(Kind::Temperature, $text, "storage-temperature:{$entry->id}:{$c->id}", $c);
                        }
                        $place->responsible_id === $actor->id || $this->ledger->tell($place->responsible, 'container_problem', 'Storage temperature outside the range', $place->path, $text, "/dashboard/custody/storage?place={$place->id}");
                    });
                }
            }

            return $entry;
        }));
    }

    /** What lies there or in a place inside it. */
    public function affected(StoragePlace $place)
    {
        return SampleContainer::query()->whereIn('storage_place_id', self::within($place));
    }
}
