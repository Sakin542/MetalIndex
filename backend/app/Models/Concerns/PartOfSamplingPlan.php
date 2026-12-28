<?php

namespace App\Models\Concerns;

use App\Models\SamplingPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Zones, runs, points and visits: whoever sees the plan sees them. */
trait PartOfSamplingPlan
{
    use BelongsToOrganization, BelongsToProject;

    /** @return BelongsTo<SamplingPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SamplingPlan::class, 'sampling_plan_id');
    }

    protected static function projectThrough(): array
    {
        return ['plan'];
    }

    /** Drafts are not for everybody, so the project alone does not decide. @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('plan', fn (Builder $plan) => $plan->visibleTo($user));
    }

    protected function tenantParents(): array
    {
        return ['sampling_plan_id' => SamplingPlan::class];
    }
}
