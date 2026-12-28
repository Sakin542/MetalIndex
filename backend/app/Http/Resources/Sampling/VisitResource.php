<?php

namespace App\Http\Resources\Sampling;

use App\Models\SamplingVisit;
use App\Models\SamplingVisitMember;
use App\Policies\RecordPolicy;
use App\Services\Projects\ProjectPlan;
use App\Services\Sampling\Visits;
use App\Support\Projects\ProjectAccess;
use App\Support\Sampling\Recurrence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** A visit to the field. Use VisitResource::rows(). Notes are not for viewers. @mixin SamplingVisit */
class VisitResource extends JsonResource
{
    public const WITH = ['plan:id,organization_id,project_id,name,version_number,status,seasons', 'plan.project:id,name,project_code,start_date,end_date', 'team.user:id,name'];

    /** @param  Collection<int, SamplingVisit>  $visits  With WITH  @return list<array<string, mixed>> */
    public static function rows(Request $request, Collection $visits): array
    {
        $visits->each->loadMissing(self::WITH);
        $access = ProjectAccess::ofRequest($request);
        $policy = app(RecordPolicy::class);
        $today = app(ProjectPlan::class)->today();
        $warnings = app(Visits::class)->warnings($visits, $request->user());

        return $visits->map(function (SamplingVisit $visit) use ($access, $policy, $today, $warnings) {
            $archived = $visit->plan->status->value === 'archived';
            $manage = ! $archived && $policy->managePlanVisible($access, $visit)->allowed();
            $internal = $access->seesInternal($visit->plan->project_id);

            return [
                'id' => $visit->id, 'plan' => $visit->plan->only(['id', 'name', 'version_number']), 'project' => $visit->plan->project->only(['id', 'name', 'project_code']),
                'start_date' => $visit->start_date->toDateString(), 'end_date' => $visit->end_date->toDateString(), 'status' => $visit->status->value, 'status_reason' => $visit->status_reason,
                'overdue' => $visit->isOverdue($today), 'every' => $visit->every, 'repeated' => $visit->series !== null, 'season' => Recurrence::seasonOf($visit->start_date->toDateString(), $visit->plan->seasons ?? []),
                'point_ids' => $visit->point_ids, 'equipment' => $visit->equipment ?? [], 'notes' => $internal ? $visit->notes : null,
                'team' => $visit->team->map(fn (SamplingVisitMember $m) => ['id' => $m->user_id, 'name' => $m->user->name, 'is_leader' => $m->is_leader])->all(),
                'warnings' => $warnings[$visit->id] ?? [], 'version' => $visit->version,
                'can' => ['update' => $manage, 'report' => ! $archived && $policy->reportVisitVisible($access, $visit)->allowed()],
            ];
        })->values()->all();
    }
}
