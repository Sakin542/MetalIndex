<?php

namespace App\Models;

use App\Enums\SampleType;
use App\Enums\SpatialKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question about the results of a project, asked again whenever they change (live), or
 * its answer at one moment (snapshot). The answers are the versions.
 */
class SpatialAnalysis extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = ['project_id', 'name', 'kind', 'environment', 'heavy_metal_id', 'pollution_index_id', 'is_preliminary', 'filters', 'settings', 'depends_on', 'seed', 'created_by', 'source_id'];

    protected $attributes = ['mode' => 'live', 'status' => 'queued', 'is_outdated' => true, 'is_shared' => false, 'is_preliminary' => false, 'revision' => 1, 'progress' => 0, 'version' => 1];

    protected function casts(): array
    {
        return [
            'kind' => SpatialKind::class, 'environment' => SampleType::class, 'filters' => 'array', 'settings' => 'array', 'depends_on' => 'array', 'seed' => 'integer',
            'is_shared' => 'boolean', 'is_outdated' => 'boolean', 'is_preliminary' => 'boolean', 'revision' => 'integer', 'progress' => 'integer', 'version' => 'integer',
            'started_at' => 'datetime', 'calculated_at' => 'datetime', 'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }

    /** @return BelongsTo<PollutionIndex, $this> */
    public function pollutionIndex(): BelongsTo
    {
        return $this->belongsTo(PollutionIndex::class);
    }

    /** @return HasMany<SpatialAnalysisVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SpatialAnalysisVersion::class);
    }

    /** The result that is shown. @return BelongsTo<SpatialAnalysisVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(SpatialAnalysisVersion::class, 'current_version_id');
    }

    /** Of a snapshot. @return BelongsTo<self, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    public function isSnapshot(): bool
    {
        return $this->mode === 'snapshot';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    /** What the page shows: snapshot, updating, failed, outdated or live. */
    public function state(): string
    {
        return match (true) {
            $this->isSnapshot() => 'snapshot',
            $this->isOpen() => 'updating',
            $this->status === 'failed' => 'failed',
            $this->is_outdated => 'outdated',
            default => 'live',
        };
    }

    /**
     * Whoever works with unapproved data in the project sees all of its analyses. Viewers see
     * those that were shared and use approved results only.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $internal = $access->internalProjects();
        $access->limitRecords($query);
        $internal === null || $query->where(fn (Builder $q) => $q->whereIn($q->qualifyColumn('project_id'), $internal)
            ->orWhere(fn (Builder $shared) => $shared->where('is_shared', true)->where('is_preliminary', false)->whereNull('archived_at')));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'heavy_metal_id' => HeavyMetal::class, 'pollution_index_id' => PollutionIndex::class, 'source_id' => self::class];
    }
}
