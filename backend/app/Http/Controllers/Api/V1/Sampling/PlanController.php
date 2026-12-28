<?php

namespace App\Http\Controllers\Api\V1\Sampling;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Sampling\ListPlansRequest;
use App\Http\Requests\Sampling\SavePlanRequest;
use App\Http\Requests\Sampling\SaveZonesRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Sampling\PlanResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Services\Access\ActivityLogger;
use App\Services\Sampling\PlanGeneration;
use App\Services\Sampling\PlanMap;
use App\Services\Sampling\PlanService;
use App\Support\Sampling\PlanSettings;
use App\Support\Sampling\SampleSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sampling plans. The routes check the policy (RecordPolicy); the services hold the rules. */
class PlanController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly PlanService $plans, private readonly PlanGeneration $generation)
    {
        parent::__construct($activity);
    }

    /** GET /sampling-plans and /projects/{project}/sampling-plans */
    public function index(ListPlansRequest $request, ?Project $project = null): JsonResponse
    {
        $this->requireView('sampling_plans.view');
        $page = PlanResource::load($request->rows())->paginate($request->perPage());

        return ApiResponse::success(PlanResource::collection($page->getCollection())->resolve($request), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => $this->mayCreate($project),
        ]);
    }

    public function store(SavePlanRequest $request, Project $project): JsonResponse
    {
        return ApiResponse::created($this->detail($request, $this->plans->create($request->user(), $project, $request->values())), 'Sampling plan created.');
    }

    public function show(Request $request, SamplingPlan $plan): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $plan));
    }

    public function update(SavePlanRequest $request, SamplingPlan $plan): JsonResponse
    {
        $plan = $this->plans->update($request->user(), $plan, $request->values(), (int) $request->validated('version'), $request->boolean('remove_points'));

        return ApiResponse::success($this->detail($request, $plan), 'Sampling plan saved.');
    }

    /** GET /sampling-plans/{plan}/strata and /exclusions */
    public function zones(Request $request, SamplingPlan $plan): JsonResponse
    {
        $strata = str_ends_with($request->path(), '/strata');
        $zones = $strata ? $plan->strata : $plan->exclusions;

        return ApiResponse::success($zones->map->only(['id', 'name', $strata ? 'weight' : 'reason', 'geometry'])->all(), meta: ['version' => $plan->version]);
    }

    public function saveZones(SaveZonesRequest $request, SamplingPlan $plan): JsonResponse
    {
        $plan = $this->plans->saveZones($request->user(), $plan, $request->isExclusion() ? 'exclusion' : 'stratum', $request->zones(), (int) $request->validated('version'));

        return ApiResponse::success($this->detail($request, $plan), $request->isExclusion() ? 'Exclusion zones saved.' : 'Strata saved.');
    }

    /** GET /sampling-plans/{plan}/map: shapes, all points and the density. */
    public function map(SamplingPlan $plan, PlanMap $map): JsonResponse
    {
        return ApiResponse::success($map->of($plan));
    }

    /** POST /sampling-plans/{plan}/check {settings?}: areas, strata and the size of a grid, before anything is saved. */
    public function check(Request $request, SamplingPlan $plan): JsonResponse
    {
        $settings = $request->validate(['settings' => ['sometimes', 'array'], ...PlanSettings::rules($plan->method)])['settings'] ?? null;

        return ApiResponse::success(PlanGeneration::check($plan, $settings));
    }

    /** GET /sampling-plans/{plan}/generate: how far the last one is. */
    public function generation(SamplingPlan $plan): JsonResponse
    {
        return ApiResponse::success(['run' => PlanResource::run($plan->latestRun)]);
    }

    /** POST /sampling-plans/{plan}/generate {version, confirm: [strata, points]} */
    public function generate(Request $request, SamplingPlan $plan): JsonResponse
    {
        $values = $request->validate(['version' => ['required', 'integer'], 'confirm' => ['sometimes', 'array', 'list'], 'confirm.*' => [Rule::in(['strata', 'points'])]]);
        $run = $this->generation->start($request->user(), $plan, (int) $values['version'], $values['confirm'] ?? []);

        return ApiResponse::success($this->detail($request, $plan), $run->isOpen() ? 'The points are being generated.' : "{$run->points_count} points generated.", $run->isOpen() ? 202 : 200);
    }

    public function cancelGeneration(Request $request, SamplingPlan $plan): JsonResponse
    {
        return ApiResponse::success(['run' => PlanResource::run($this->generation->cancel($request->user(), $plan))], 'Stopped.');
    }

    public function approve(Request $request, SamplingPlan $plan): JsonResponse
    {
        $version = $request->validate(['version' => ['required', 'integer']])['version'];

        return ApiResponse::success($this->detail($request, $this->plans->approve($request->user(), $plan, (int) $version)), 'Sampling plan approved.');
    }

    public function archive(Request $request, SamplingPlan $plan): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return ApiResponse::success($this->detail($request, $this->plans->archive($request->user(), $plan, $reason)), 'Sampling plan archived.');
    }

    public function restore(Request $request, SamplingPlan $plan): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->plans->restore($request->user(), $plan)), 'Sampling plan restored.');
    }

    /** GET /sampling-plans/{plan}/versions: the newest first. */
    public function versions(Request $request, SamplingPlan $plan): JsonResponse
    {
        $versions = PlanResource::load($plan->versions()->visibleTo($request->user()))->addSelect('version_note')->orderByDesc('version_number')->get();

        return ApiResponse::success($versions->map(fn (SamplingPlan $v) => [...(new PlanResource($v))->resolve($request), 'version_note' => $v->version_note])->all());
    }

    /** POST /sampling-plans/{plan}/versions {reason} */
    public function storeVersion(Request $request, SamplingPlan $plan): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        return ApiResponse::created($this->detail($request, $this->plans->newVersion($request->user(), $plan, $reason)), 'New version started.');
    }

    /** GET /sampling-plans/{plan}/history */
    public function history(Request $request, SamplingPlan $plan): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);

        return ApiResponse::paginated(ActivityLog::query()->with('user:id,name')->where('subject_type', $plan->getMorphClass())->where('subject_id', $plan->getKey())->latest('id')->paginate(20), OrganizationActivityResource::class);
    }

    /** GET /sampling-plans/sample-size?deviation=&margin=&confidence= */
    public function sampleSize(Request $request): JsonResponse
    {
        $this->requireView('sampling_plans.view');
        $values = $request->validate(['deviation' => ['required', 'numeric', 'gt:0', 'lte:1000000000'], 'margin' => ['required', 'numeric', 'gt:0', 'lte:1000000000'], 'confidence' => ['required', 'integer', Rule::in(array_keys(SampleSize::Z))]]);

        return ApiResponse::success(SampleSize::forMean((float) $values['deviation'], (float) $values['margin'], (int) $values['confidence']));
    }

    /** @return array<string, mixed> */
    private function detail(Request $request, SamplingPlan $plan): array
    {
        $this->access(fresh: true);

        return PlanResource::detail($request, $plan);
    }

    /** In this project; without one, in any project of the person. */
    private function mayCreate(?Project $project): bool
    {
        $access = $this->access();
        $open = fn (int $id) => $access->worksIn($id) && $access->stoppedAs($id) === null;

        return $access->may('sampling_plans.create') && ($project !== null ? $open($project->id) : Project::query()->visibleTo($this->user())->pluck('id')->contains($open));
    }
}
