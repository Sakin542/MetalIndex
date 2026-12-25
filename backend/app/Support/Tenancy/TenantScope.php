<?php

namespace App\Support\Tenancy;

use App\Exceptions\TenancyException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Added to every query of a tenant model by App\Models\Concerns\BelongsToOrganization. */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = TenantContext::current();

        if ($context->seesEverything()) {
            return;
        }

        $column = $model->qualifyColumn('organization_id');
        $id = $context->id();

        match ($model::tenancy()) {
            Tenancy::Owned => $builder->where($column, $id ?? throw TenancyException::notSet($model::class)),
            Tenancy::Platform => $id === null ? $builder->whereNull($column) : $builder->where($column, $id),
            Tenancy::Shared, Tenancy::Personal => $builder->where(fn (Builder $q) => $q->whereNull($column)
                ->when($id !== null, fn (Builder $own) => $own->orWhere($column, $id))),
        };
    }
}
