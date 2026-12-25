<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\AnalysisType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A statistical, spatial or pollution-index analysis of a project.
 */
class Analysis extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory;

    protected $table = 'analyses';

    protected $fillable = [
        'project_id',
        'dataset_id',
        'name',
        'analysis_code',
        'analysis_type',
        'description',
        'analysis_parameters',
        'methodology_description',
        'status',
        'created_by',
        'started_at',
        'completed_at',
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
            'analysis_type' => AnalysisType::class,
            'status' => AnalysisStatus::class,
            'analysis_parameters' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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

    /** @return HasMany<AnalysisVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(AnalysisVersion::class)->orderBy('version_number');
    }

    /** @return HasMany<IndexResult, $this> */
    public function indexResults(): HasMany
    {
        return $this->hasMany(IndexResult::class);
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function nextVersionNumber(): int
    {
        return (int) $this->versions()->max('version_number') + 1;
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'dataset_id' => Dataset::class];
    }
}
