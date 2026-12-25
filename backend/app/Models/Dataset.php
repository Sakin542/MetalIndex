<?php

namespace App\Models;

use App\Enums\DatasetSourceType;
use App\Enums\DatasetStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An imported or uploaded dataset. Each new file becomes a DatasetVersion.
 */
class Dataset extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, SoftDeletes;

    protected $fillable = [
        'project_id',
        'name',
        'dataset_code',
        'description',
        'source_type',
        'file_path',
        'file_format',
        'uploaded_by',
        'status',
        'record_count',
        'metadata',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'source_type' => DatasetSourceType::class,
            'status' => DatasetStatus::class,
            'record_count' => 'integer',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<DatasetVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DatasetVersion::class)->orderBy('version_number');
    }

    /** @return HasMany<Analysis, $this> */
    public function analyses(): HasMany
    {
        return $this->hasMany(Analysis::class);
    }

    public function nextVersionNumber(): int
    {
        return (int) $this->versions()->max('version_number') + 1;
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
