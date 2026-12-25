<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Work in a project with a person and a date: a task, or a planned sampling. */
class ProjectTask extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory;

    protected $fillable = ['project_id', 'kind', 'title', 'description', 'assigned_to', 'due_date', 'status', 'completed_at', 'created_by'];

    protected $attributes = ['kind' => 'task', 'status' => 'open'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
