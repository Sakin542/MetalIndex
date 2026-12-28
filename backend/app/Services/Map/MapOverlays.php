<?php

namespace App\Services\Map;

use App\Enums\PlanPointStatus;
use App\Enums\SamplingPlanStatus;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What earlier steps know about places: study areas, and the plans of one project. */
class MapOverlays
{
    private const MAX_POINTS = 5000;

    /** @return array<string, mixed> */
    public function of(User $user, ?Project $project, bool $plans): array
    {
        $areas = ProjectStudyArea::query()->visibleTo($user)->whereNotNull('boundary')->whereHas('project')->with('project:id,organization_id,name')
            ->when($project !== null, fn (Builder $q) => $q->where('project_id', $project->id))->limit(500)->get();
        $answer = [
            'study_areas' => $areas->map(fn (ProjectStudyArea $area) => ['id' => $area->id, 'name' => $area->name, 'project' => $area->project->only(['id', 'name']), 'geometry' => $area->boundary])->all(),
            'plans' => [], 'points' => [], 'points_total' => 0, 'strata' => [], 'exclusions' => [],
        ];
        if ($project === null || ! $plans) {
            return $answer;
        }

        // The policy of the plans: viewers only see approved ones.
        $rows = SamplingPlan::query()->visibleTo($user)->where('project_id', $project->id)->whereNot('status', SamplingPlanStatus::Archived)->with(['strata', 'exclusions'])->get()->keyBy('id');
        $points = SamplingPlanPoint::query()->visibleTo($user)->whereIn('sampling_plan_id', $rows->keys())->whereIn('status', PlanPointStatus::used())->whereNull('sampling_site_id');
        $zones = fn (string $relation) => $rows->flatMap(fn (SamplingPlan $plan) => $plan->{$relation}->map(fn ($zone) => ['id' => $zone->id, 'name' => $zone->name, 'plan_id' => $plan->id, 'geometry' => $zone->geometry]))->values()->all();

        return [
            ...$answer,
            'plans' => $rows->map(fn (SamplingPlan $plan) => ['id' => $plan->id, 'name' => $plan->name, 'status' => $plan->status->value])->values()->all(),
            'points_total' => (clone $points)->count(),
            'points' => $points->orderBy('id')->limit(self::MAX_POINTS)->get()->map(fn (SamplingPlanPoint $p) => [
                'id' => $p->id, 'plan_id' => $p->sampling_plan_id, 'label' => $p->label, 'status' => $p->status->value, 'latitude' => (float) $p->latitude, 'longitude' => (float) $p->longitude,
            ])->all(),
            'strata' => $zones('strata'), 'exclusions' => $zones('exclusions'),
        ];
    }
}
