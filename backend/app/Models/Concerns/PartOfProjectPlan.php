<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Objectives, study area and milestones: planned by the managers of the project, never changed by two people at once (version). */
trait PartOfProjectPlan
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
