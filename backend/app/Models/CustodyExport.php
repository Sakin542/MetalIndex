<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/** A custody form as PDF, of one transfer or one sample. */
class CustodyExport extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['project_id', 'sample_id', 'sample_transfer_id', 'status', 'file_path', 'created_by', 'request_key'];

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_id' => Sample::class, 'sample_transfer_id' => SampleTransfer::class];
    }
}
