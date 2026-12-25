<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * For models that belong to an organization. The record, and every parent the factory
 * makes for it, gets the organization_id that was given, else the current organization,
 * else the organization of the parents that were given, else a new one.
 */
abstract class TenantFactory extends Factory
{
    public function create($attributes = [], ?Model $parent = null)
    {
        $organization = is_array($attributes) ? $this->organizationFor($attributes) : TenantContext::current()->id();

        if ($organization === null) {
            return parent::create($attributes, $parent);
        }

        return TenantContext::current()->run($organization, fn () => parent::create($attributes, $parent));
    }

    private function organizationFor(array $attributes): ?int
    {
        $given = $attributes['organization_id'] ?? null;

        return ($given instanceof Model ? $given->getKey() : $given)
            ?? TenantContext::current()->id()
            ?? $this->organizationOfParents($attributes)
            ?? ($this->modelName()::tenancy() === Tenancy::Owned ? Organization::factory()->create()->getKey() : null);
    }

    private function organizationOfParents(array $attributes): ?int
    {
        $keys = array_map(fn ($value) => $value instanceof Model ? $value->getKey() : $value, $attributes);
        $keys = array_filter($keys, fn ($value) => is_int($value) || is_string($value));
        $model = $this->newModel()->setRawAttributes($keys);
        $parents = (fn () => $this->tenantParents())->call($model);

        foreach ($parents as $column => $class) {
            $id = $class === null || ! isset($keys[$column]) ? null
                : DB::table((new $class)->getTable())->where('id', $keys[$column])->value('organization_id');

            if ($id !== null) {
                return $id;
            }
        }

        return null;
    }
}
