<?php

namespace App\Models;

use App\Enums\EnvironmentalMedium;
use App\Enums\SamplingMethod;
use App\Enums\SamplingPlanStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One version of a sampling plan: where, how many and when. `version` guards against lost changes, `version_number` is what people see. */
class SamplingPlan extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, HasVersion;

    protected $fillable = [
        'project_id', 'name', 'objective', 'sample_environment', 'method', 'area_source', 'area', 'line', 'settings', 'seasons',
        'target_points', 'target_density', 'target_density_source', 'assumptions', 'field_requirements',
    ];

    protected $attributes = ['status' => 'draft', 'version_number' => 1, 'version' => 1, 'settings' => '{}'];

    protected function casts(): array
    {
        return [
            'sample_environment' => EnvironmentalMedium::class, 'method' => SamplingMethod::class, 'status' => SamplingPlanStatus::class, 'status_before_archive' => SamplingPlanStatus::class,
            'area' => 'array', 'line' => 'array', 'settings' => 'array', 'seasons' => 'array', 'field_requirements' => 'array', 'target_density' => 'float', 'target_points' => 'integer',
            'approved_at' => 'datetime', 'version' => 'integer', 'version_number' => 'integer',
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

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<SamplingPlanZone, $this> */
    public function strata(): HasMany
    {
        return $this->hasMany(SamplingPlanZone::class)->where('kind', 'stratum')->orderBy('position');
    }

    /** @return HasMany<SamplingPlanZone, $this> */
    public function exclusions(): HasMany
    {
        return $this->hasMany(SamplingPlanZone::class)->where('kind', 'exclusion')->orderBy('position');
    }

    /** @return HasMany<SamplingPlanPoint, $this> */
    public function points(): HasMany
    {
        return $this->hasMany(SamplingPlanPoint::class);
    }

    /** @return HasMany<SamplingVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(SamplingVisit::class);
    }

    /** @return HasMany<SamplingPlanRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(SamplingPlanRun::class);
    }

    /** @return HasOne<SamplingPlanRun, $this> */
    public function latestRun(): HasOne
    {
        return $this->hasOne(SamplingPlanRun::class)->latestOfMany();
    }

    /** @return HasOne<SamplingPlanRun, $this> The run its points come from */
    public function pointsRun(): HasOne
    {
        return $this->hasOne(SamplingPlanRun::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q->where('status', 'done'));
    }

    /** All versions of this plan, this one too. @return Builder<self> */
    public function versions(): Builder
    {
        $root = $this->root_plan_id ?? $this->id;

        return self::query()->where('project_id', $this->project_id)->where(fn (Builder $q) => $q->whereKey($root)->orWhere('root_plan_id', $root));
    }


    /** Viewers only see the approved version. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->limitRecords($query);
        $internal = $access->internalProjects();
        $internal === null || $query->where(fn (Builder $q) => $q->where($q->qualifyColumn('status'), SamplingPlanStatus::Approved)->orWhereIn($q->qualifyColumn('project_id'), $internal));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'root_plan_id' => self::class];
    }
}
