<?php

namespace App\Services\Metals;

use App\Exceptions\ApiException;
use App\Models\HeavyMetal;
use App\Models\MetalGroup;
use App\Models\MetalGroupItem;
use App\Models\Organization;
use App\Models\OrganizationMetal;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Units\UnitPreferences;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What an organization chose for the metals: favourites, order, units and saved groups. The metals themselves are never touched. */
class MetalSettings
{
    public function __construct(private readonly MetalLive $live, private readonly ActivityLogger $activity, private readonly UnitPreferences $units) {}

    /** @return Collection<int, OrganizationMetal> by ID of the metal */
    public function all(): Collection
    {
        return OrganizationMetal::query()->get()->keyBy('heavy_metal_id');
    }

    /** @param  array{is_favourite?: bool, display_units?: array<string, string|null>|null, version: int}  $values */
    public function save(User $actor, HeavyMetal $metal, array $values): OrganizationMetal
    {
        return $this->locked(function () use ($actor, $metal, $values) {
            $own = OrganizationMetal::query()->where('heavy_metal_id', $metal->id)->first();
            ($own->version ?? 0) === (int) $values['version'] || throw new ApiException('Somebody else changed this in the meantime. Load it again before you save, so their change is not lost.', 409, errorCode: 'edit_conflict');
            $own ??= new OrganizationMetal(['heavy_metal_id' => $metal->id]);
            $before = $own->only(['is_favourite', 'display_units']);
            array_key_exists('is_favourite', $values) && $own->is_favourite = (bool) $values['is_favourite'];
            if (array_key_exists('display_units', $values)) {
                $units = array_filter($values['display_units'] ?? []);
                ksort($units);
                $own->display_units = $units ?: null;
            }
            $after = $own->only(['is_favourite', 'display_units']);
            if ($before != $after) { // in any order: MySQL sorts the keys of JSON
                $own->save();
                $this->units->forget();
                $this->activity->log('metals', 'metal_settings_changed', "Changed how the organization shows {$metal->name} ({$metal->symbol})", $metal, self::words($before), self::words($after), actor: $actor);
                $this->live->ofOrganization('settings', $metal->id, 'updated', $own->version);
            }

            return $own;
        });
    }

    /** @param  list<int>  $ids  @param  list<int>  $before  The order this person saw */
    public function order(User $actor, array $ids, array $before): void
    {
        $this->locked(function () use ($actor, $ids, $before) {
            $own = $this->all();
            $now = $own->whereNotNull('position')->sortBy('position')->pluck('heavy_metal_id')->map(intval(...))->all();
            $now === $before || throw new ApiException('Somebody else changed the order in the meantime. Look at theirs before you save, so it is not lost.', 409, errorCode: 'edit_conflict');
            $changed = false;
            foreach ($own->whereNotNull('position')->whereNotIn('heavy_metal_id', $ids) as $row) {
                $row->update(['position' => null]);
                $changed = true;
            }
            foreach ($ids as $place => $id) {
                $row = $own->get($id) ?? new OrganizationMetal(['heavy_metal_id' => $id]);
                $row->position = $place + 1;
                $changed = $row->isDirty() || $changed;
                $row->save();
            }
            if ($changed) {
                $symbols = HeavyMetal::query()->whereKey($ids)->pluck('symbol', 'id');
                $this->activity->log('metals', 'metals_ordered', 'Changed the order of the metals', new: ['order' => collect($ids)->map(fn (int $id) => $symbols[$id])->implode(', ')], actor: $actor);
                $this->live->ofOrganization('settings', null, 'order', null);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function groups(): array
    {
        return MetalGroup::query()->with(['items', 'creator:id,name'])->orderBy('name')->get()->map(self::group(...))->all();
    }

    /** @return array<string, mixed> */
    public static function group(MetalGroup $group): array
    {
        $group->loadMissing(['items', 'creator:id,name']);

        return [...$group->only(['id', 'name', 'description', 'version']), 'metal_ids' => $group->items->pluck('heavy_metal_id')->all(), 'created_by' => $group->creator?->only(['id', 'name'])];
    }

    /** @param  array{name: string, description?: string|null, metal_ids: list<int>}  $values */
    public function saveGroup(User $actor, ?MetalGroup $group, array $values, int $version = 0): MetalGroup
    {
        return $this->locked(function () use ($actor, $group, $values, $version) {
            $isNew = $group === null;
            $group = $isNew ? new MetalGroup(['created_by' => $actor->getKey()]) : MetalGroup::query()->lockForUpdate()->findOrFail($group->id);
            $isNew || $group->requireVersion($version);
            $before = $isNew ? [] : $group->items()->pluck('heavy_metal_id')->all();
            $group->fill(['name' => $values['name'], 'description' => $values['description'] ?? null]);
            $ids = array_map(intval(...), $values['metal_ids']);
            if (! $isNew && ! $group->isDirty() && $before === $ids) {
                return $group;
            }
            // Only its metals changed: still a new version of the group.
            $isNew || $group->isDirty() || $group->version = $group->version + 1;
            $group->save();
            MetalGroupItem::query()->where('metal_group_id', $group->id)->get()->each->delete();
            foreach ($ids as $place => $id) {
                MetalGroupItem::query()->create(['metal_group_id' => $group->id, 'heavy_metal_id' => $id, 'position' => $place]);
            }
            $symbols = HeavyMetal::query()->whereKey([...$before, ...$ids])->pluck('symbol', 'id');
            $names = fn (array $list) => collect($list)->map(fn (int $id) => $symbols[$id])->implode(', ');
            $this->activity->log('metals', $isNew ? 'metal_group_created' : 'metal_group_updated', ($isNew ? 'Created' : 'Changed')." the saved group {$group->name}", $group, $isNew ? null : ['metals' => $names($before)], ['metals' => $names($ids)], actor: $actor);
            $this->live->ofOrganization('group', $group->id, $isNew ? 'created' : 'updated', $group->version);

            return $group->unsetRelations();
        });
    }

    public function deleteGroup(User $actor, MetalGroup $group): void
    {
        $this->locked(function () use ($actor, $group) {
            $group->items->each->delete();
            $group->delete();
            $this->activity->log('metals', 'metal_group_deleted', "Deleted the saved group {$group->name}", $group, actor: $actor);
            $this->live->ofOrganization('group', $group->id, 'deleted', null);
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function locked(\Closure $work): mixed
    {
        return DB::transaction(function () use ($work) {
            Organization::query()->lockForUpdate()->findOrFail(TenantContext::current()->requireId(self::class));

            return $work();
        });
    }

    /** @param  array<string, mixed>  $values  @return array<string, string> */
    private static function words(array $values): array
    {
        return ['favourite' => $values['is_favourite'] ? 'yes' : 'no', 'units' => collect($values['display_units'] ?? [])->map(fn ($unit, $type) => str_replace('_', ' ', $type).": {$unit}")->implode(', ') ?: 'as for all metals'];
    }
}
