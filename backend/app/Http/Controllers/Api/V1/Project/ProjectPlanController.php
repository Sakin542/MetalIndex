<?php

namespace App\Http\Controllers\Api\V1\Project;

use App\Enums\MilestoneStatus;
use App\Enums\ObjectiveStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Project\SaveMilestoneRequest;
use App\Http\Requests\Project\SaveObjectiveRequest;
use App\Http\Requests\Project\SaveStudyAreaRequest;
use App\Http\Resources\Project\MilestoneResource;
use App\Http\Resources\Project\ObjectiveResource;
use App\Http\Resources\Project\StudyAreaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use App\Services\Projects\ProjectPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Objectives, study area and milestones of a project. The routes check the policy (RecordPolicy). */
class ProjectPlanController extends Controller
{
    public function __construct(private readonly ProjectPlan $plan) {}

    public function objectives(Request $request, Project $project): JsonResponse
    {
        return ApiResponse::success(ObjectiveResource::collection($project->objectives()->with('owner:id,name')->get())->resolve($request));
    }

    public function storeObjective(SaveObjectiveRequest $request, Project $project): JsonResponse
    {
        return ApiResponse::created(new ObjectiveResource($this->plan->addObjective($request->user(), $project, $request->validated())), 'Objective saved.');
    }

    public function updateObjective(SaveObjectiveRequest $request, Project $project, ProjectObjective $objective): JsonResponse
    {
        return ApiResponse::success(new ObjectiveResource($this->plan->updateObjective($request->user(), $project, $objective, $request->safe()->except('version'), (int) $request->validated('version'))), 'Objective saved.');
    }

    public function destroyObjective(Request $request, Project $project, ProjectObjective $objective): JsonResponse
    {
        $this->plan->removeObjective($request->user(), $project, $objective);

        return ApiResponse::success(message: 'Objective removed.');
    }

    /** {ids: [...]}: every objective in the new order. */
    public function orderObjectives(Request $request, Project $project): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'list'], 'ids.*' => ['integer', 'distinct']])['ids'];
        $this->plan->orderObjectives($request->user(), $project, array_map(intval(...), $ids));

        return $this->objectives($request, $project);
    }

    public function reportObjective(Request $request, Project $project, ProjectObjective $objective): JsonResponse
    {
        $status = $request->validate(['status' => ['required', Rule::enum(ObjectiveStatus::class)]])['status'];

        return ApiResponse::success(new ObjectiveResource($this->plan->report($request->user(), $project, $objective, ObjectiveStatus::from($status))), 'Status changed.');
    }

    public function studyArea(Request $request, Project $project): JsonResponse
    {
        $area = $project->studyArea;

        // data is left out of the answer when it is null
        return ApiResponse::success($area === null ? null : new StudyAreaResource($area), $area === null ? 'This project has no study area yet.' : 'Request completed successfully');
    }

    public function saveStudyArea(SaveStudyAreaRequest $request, Project $project): JsonResponse
    {
        $version = $request->validated('version');

        return ApiResponse::success(new StudyAreaResource($this->plan->saveStudyArea($request->user(), $project, $request->safe()->except('version'), $version === null ? null : (int) $version)), 'Study area saved.');
    }

    public function milestones(Request $request, Project $project): JsonResponse
    {
        return ApiResponse::success(MilestoneResource::collection($project->milestones()->with('owner:id,name')->get())->resolve($request), meta: ['today' => $this->plan->today()]);
    }

    public function storeMilestone(SaveMilestoneRequest $request, Project $project): JsonResponse
    {
        return ApiResponse::created(new MilestoneResource($this->plan->addMilestone($request->user(), $project, $request->validated())), 'Milestone saved.');
    }

    /** Five milestones to start with; they are edited like any other. */
    public function starterMilestones(Request $request, Project $project): JsonResponse
    {
        $this->plan->addStarterMilestones($request->user(), $project);

        return $this->milestones($request, $project);
    }

    public function updateMilestone(SaveMilestoneRequest $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        return ApiResponse::success(new MilestoneResource($this->plan->updateMilestone($request->user(), $project, $milestone, $request->safe()->except('version'), (int) $request->validated('version'))), 'Milestone saved.');
    }

    public function destroyMilestone(Request $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        $this->plan->removeMilestone($request->user(), $project, $milestone);

        return ApiResponse::success(message: 'Milestone removed.');
    }

    public function reportMilestone(Request $request, Project $project, ProjectMilestone $milestone): JsonResponse
    {
        $status = $request->validate(['status' => ['required', Rule::enum(MilestoneStatus::class)]])['status'];

        return ApiResponse::success(new MilestoneResource($this->plan->report($request->user(), $project, $milestone, MilestoneStatus::from($status))), 'Status changed.');
    }
}
