<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For records that belong to exactly one organization. */
trait BelongsToOrganization
{
    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @param  Builder<static>  $query */
    public function scopeOfOrganization(Builder $query, Organization $organization): void
    {
        $query->where($this->qualifyColumn('organization_id'), $organization->getKey());
    }
}
