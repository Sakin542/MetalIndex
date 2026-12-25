<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** One person in one project (project_user). Through this class the row gets its organization. */
class ProjectMember extends Pivot
{
    use BelongsToOrganization;

    protected $table = 'project_user';

    public $incrementing = true;

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
