<?php

namespace App\Http\Resources\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\SamplingPlanStatus;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanRun;
use App\Policies\RecordPolicy;
use App\Services\Sampling\PlanGeneration;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A sampling plan as a row of a list; detail() adds what the builder and the page of the plan need. @mixin SamplingPlan */
class PlanResource extends JsonResource
{
    private const LIST = ['id', 'organization_id', 'project_id', 'root_plan_id', 'version_number', 'name', 'sample_environment', 'method', 'target_points', 'status', 'created_by', 'approved_at', 'created_at', 'updated_at', 'version'];

    /** @param  bool  $all  Without: no shapes, they can be large */
    public static function load($query, bool $all = false)
    {
        return $query->when(! $all, fn ($q) => $q->select(self::LIST))->with(['project:id,name,project_code,status', 'creator:id,name', ...($all ? ['approver:id,name'] : [])])->withCount([
            'points as points_used' => fn ($q) => $q->used(), 'points as points_undecided' => fn ($q) => $q->where('status', PlanPointStatus::Suggested),
            'points as points_without_site' => fn ($q) => $q->where('status', PlanPointStatus::Accepted)->whereNull('sampling_site_id'), 'visits',
        ]);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'version_number' => $this->version_number, 'project' => $this->project->only(['id', 'name', 'project_code']),
            'sample_environment' => $this->sample_environment->value, 'method' => $this->method->value, 'target_points' => $this->target_points, 'status' => $this->status->value,
            'points' => $this->points_used, 'undecided' => $this->points_undecided, 'without_site' => $this->points_without_site, 'visits' => $this->visits_count,
            'created_by' => $this->creator?->name, 'approved_at' => $this->approved_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'version' => $this->version, 'can' => $this->abilities(ProjectAccess::ofRequest($request)),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Request $request, SamplingPlan $plan): array
    {
        $plan = self::load(SamplingPlan::query(), all: true)->with(['strata', 'exclusions', 'latestRun', 'pointsRun'])->findOrFail($plan->getKey());

        return [
            ...(new self($plan))->resolve($request), 'version_note' => $plan->version_note, 'objective' => $plan->objective, 'assumptions' => $plan->assumptions,
            'area_source' => $plan->area_source, 'area' => $plan->area, 'line' => $plan->line, 'settings' => (object) $plan->settings, 'seasons' => $plan->seasons, 'field_requirements' => (object) ($plan->field_requirements ?? []),
            'target_density' => $plan->target_density, 'target_density_source' => $plan->target_density_source, 'approved_by' => $plan->approver?->name,
            'strata' => $plan->strata->map->only(['id', 'name', 'weight', 'geometry'])->all(), 'exclusions' => $plan->exclusions->map->only(['id', 'name', 'reason', 'geometry'])->all(),
            'run' => self::run($plan->latestRun), 'generated' => self::run($plan->pointsRun), 'outdated' => PlanGeneration::outdated($plan),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function run(?SamplingPlanRun $run): ?array
    {
        return $run === null ? null : [
            'id' => $run->id, 'status' => $run->status, 'progress' => $run->progress, 'message' => $run->message, 'points' => $run->points_count, 'algorithm_version' => $run->algorithm_version,
            'settings' => (object) $run->input['settings'], 'summary' => $run->summary, 'created_at' => $run->created_at?->toIso8601String(), 'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, bool> */
    private function abilities(ProjectAccess $access): array
    {
        $policy = app(RecordPolicy::class);
        $update = $policy->abilities($access, $this->resource)['update'];
        $manage = $policy->managePlanVisible($access, $this->resource)->allowed();
        $status = $this->status;

        return [
            'update' => $update && $status === SamplingPlanStatus::Draft, 'approve' => $manage && $status === SamplingPlanStatus::Draft, 'new_version' => $update && $status !== SamplingPlanStatus::Draft,
            'archive' => $manage && $status !== SamplingPlanStatus::Archived, 'restore' => $manage && $status === SamplingPlanStatus::Archived,
            'create_sites' => $manage && $status === SamplingPlanStatus::Approved && $access->may('sampling_sites.create'), 'schedule' => $manage && in_array($status, [SamplingPlanStatus::Draft, SamplingPlanStatus::Approved], true),
        ];
    }
}
