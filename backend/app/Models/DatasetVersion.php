<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of a dataset file, identified by its checksum.
 */
class DatasetVersion extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'dataset_id',
        'version_number',
        'file_path',
        'checksum',
        'change_summary',
        'record_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'record_count' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Dataset, $this> */
    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function tenantParents(): array
    {
        return ['dataset_id' => Dataset::class];
    }

    protected static function projectThrough(): array
    {
        return ['dataset'];
    }
}
