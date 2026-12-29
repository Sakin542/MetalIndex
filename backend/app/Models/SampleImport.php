<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/** One confirmed import of a CSV file: how far it is and what became of its rows. */
class SampleImport extends Model
{
    use BelongsToOrganization, BelongsToProject;

    public const OPEN = ['queued', 'running'];

    protected $fillable = ['project_id', 'user_id', 'file_path', 'original_name', 'settings', 'status', 'total', 'processed', 'imported', 'existing', 'refused', 'problems'];

    protected $attributes = ['status' => 'queued', 'total' => 0, 'processed' => 0, 'imported' => 0, 'existing' => 0, 'refused' => 0];

    protected function casts(): array
    {
        return ['settings' => 'array', 'problems' => 'array', 'total' => 'integer', 'processed' => 'integer', 'imported' => 'integer', 'existing' => 'integer', 'refused' => 'integer'];
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
