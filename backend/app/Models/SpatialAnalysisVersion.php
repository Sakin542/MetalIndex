<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One calculated result with everything it was made from. It never changes. Old ones of a
 * live analysis are deleted after a while, unless they were exported or are a snapshot.
 */
class SpatialAnalysisVersion extends Model
{
    use BelongsToOrganization, BelongsToProject, ProtectsScientificHistory;

    /** Everything but the large columns. */
    public const LIST = ['id', 'organization_id', 'spatial_analysis_id', 'number', 'reason', 'filters', 'settings', 'seed', 'software', 'sites_count', 'results_count', 'data', 'duration_ms', 'is_kept', 'created_by', 'created_at'];

    public const UPDATED_AT = null;

    protected $fillable = ['spatial_analysis_id', 'number', 'reason', 'filters', 'settings', 'seed', 'software', 'sites_count', 'results_count', 'data', 'inputs', 'result', 'duration_ms', 'is_kept', 'created_by'];

    protected $attributes = ['is_kept' => false];

    protected function casts(): array
    {
        return ['filters' => 'array', 'settings' => 'array', 'software' => 'array', 'data' => 'array', 'inputs' => 'array', 'result' => 'array', 'is_kept' => 'boolean', 'number' => 'integer', 'seed' => 'integer'];
    }

    /** @return BelongsTo<SpatialAnalysis, $this> */
    public function analysis(): BelongsTo
    {
        return $this->belongsTo(SpatialAnalysis::class, 'spatial_analysis_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Made from results that nobody had approved: never for viewers. */
    public function isPreliminary(): bool
    {
        return $this->filters['status'] !== 'approved';
    }

    protected function mutableColumns(): array
    {
        return ['is_kept'];
    }

    protected function deletionIsLocked(): bool
    {
        return (bool) $this->getRawOriginal('is_kept');
    }

    protected function tenantParents(): array
    {
        return ['spatial_analysis_id' => SpatialAnalysis::class];
    }

    protected static function projectThrough(): array
    {
        return ['analysis'];
    }
}
