<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Models\SamplingVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was written down during one visit to the field, with the project of that visit. */
trait PartOfVisit
{
    use BelongsToOrganization, BelongsToProject;

    /** @return BelongsTo<SamplingVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SamplingVisit::class, 'sampling_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('sampling_visit_id'), SamplingVisit::query()->visibleTo($user)->select('sampling_visits.id'));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sampling_visit_id' => SamplingVisit::class, ...$this->alsoOf()];
    }

    /** More foreign keys: column => model. @return array<string, class-string> */
    protected function alsoOf(): array
    {
        return [];
    }
}
