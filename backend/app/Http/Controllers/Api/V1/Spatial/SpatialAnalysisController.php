<?php

namespace App\Http\Controllers\Api\V1\Spatial;

use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Spatial\CheckAnalysisRequest;
use App\Http\Requests\Spatial\ListAnalysesRequest;
use App\Http\Requests\Spatial\SaveAnalysisRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Spatial\SpatialAnalysisResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Services\Access\ActivityLogger;
use App\Services\Spatial\Calculation;
use App\Services\Spatial\SpatialAnalyses;
use App\Services\Spatial\SpatialOptions;
use App\Services\Spatial\SpatialRuns;
use App\Services\Spatial\VersionCompare;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Spatial analyses (SPATIAL.md). The routes check the policy; a calculation always runs in the queue. */
class SpatialAnalysisController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly SpatialAnalyses $analyses, private readonly SpatialRuns $runs)
    {
        parent::__construct($activity);
    }

    /** GET /spatial-analyses and /projects/{project}/spatial-analyses */
    public function index(ListAnalysesRequest $request, ?Project $project = null): JsonResponse
    {
        $this->requireView('gis.view');
        $page = $request->rows()->with(SpatialAnalysisResource::WITH)->paginate($request->perPage());

        return ApiResponse::success(SpatialAnalysisResource::collection($page->getCollection())->resolve($request), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => $this->mayCreate($project),
        ]);
    }

    /** GET /projects/{project}/spatial-options?environment=&metal_id=: what can be chosen in the form. */
    public function options(Request $request, Project $project, SpatialOptions $options): JsonResponse
    {
        $this->requireView('gis.view');
        $values = $request->validate(['environment' => ['nullable', Rule::enum(SampleType::class)->except([SampleType::Other])], 'metal_id' => ['nullable', 'integer']]);

        return ApiResponse::success($options->of($project, isset($values['environment']) ? SampleType::from($values['environment']) : null, isset($values['metal_id']) ? (int) $values['metal_id'] : null, $this->access()->seesInternal($project->id)));
    }

    /** POST /projects/{project}/spatial-analyses/check */
    public function check(CheckAnalysisRequest $request, Project $project, Calculation $calculation): JsonResponse
    {
        $this->requireWork($project);
        $filters = $request->chosen();
        $filters['status'] === 'approved' || $this->access()->seesInternal($project->id) || $this->access()->refuse($project->id);

        return ApiResponse::success($calculation->check($project->id, $request->kind(), $filters));
    }

    public function store(SaveAnalysisRequest $request, Project $project): JsonResponse
    {
        $this->requireWork($project);
        $analysis = $this->analyses->create($request->user(), $project, $request->values());

        return $this->accepted($request, $analysis, 'The analysis is being calculated.');
    }

    public function show(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        return ApiResponse::success(SpatialAnalysisResource::detail($request, $analysis));
    }

    public function update(SaveAnalysisRequest $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->analyses->update($request->user(), $analysis, $request->values(), (int) $request->validated('version'));

        return $this->accepted($request, $analysis, 'Analysis saved.');
    }

    public function run(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->analyses->run($request->user(), $analysis);

        return $this->accepted($request, $analysis, 'The analysis is being calculated.');
    }

    public function cancel(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->runs->cancel($request->user(), $analysis);

        return $this->detail($request, $analysis, 'The calculation was stopped.');
    }

    public function snapshot(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:150']])['name'];

        return ApiResponse::created(SpatialAnalysisResource::detail($request, $this->analyses->snapshot($request->user(), $analysis, $name)), 'Snapshot saved.');
    }

    public function share(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $shared = (bool) $request->validate(['shared' => ['required', 'boolean']])['shared'];
        $this->analyses->share($request->user(), $analysis, $shared);

        return $this->detail($request, $analysis, $shared ? 'Viewers of the project can see this analysis now.' : 'Viewers do not see this analysis any more.');
    }

    public function archive(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->analyses->archive($request->user(), $analysis);

        return $this->detail($request, $analysis, 'Analysis archived.');
    }

    public function restore(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->analyses->restore($request->user(), $analysis);

        return $this->detail($request, $analysis, 'Analysis restored.');
    }

    public function status(SpatialAnalysis $analysis): JsonResponse
    {
        return ApiResponse::success(SpatialAnalysisResource::status($analysis));
    }

    /** GET /spatial-analyses/{analysis}/result?version=: the last good one, also while the next is calculated. */
    public function result(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $number = $request->validate(['version' => ['nullable', 'integer', 'min:1']])['version'] ?? null;

        return ApiResponse::success(SpatialAnalysisResource::result($this->version($analysis, $number === null ? null : (int) $number), full: true));
    }

    /** GET /spatial-analyses/{analysis}/versions: the newest first. */
    public function versions(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);
        $page = $analysis->versions()->select(SpatialAnalysisVersion::LIST)->with('creator:id,name')->when(! $this->access()->seesInternal($analysis->project_id), fn ($q) => $q->where('filters->status', 'approved'))->orderByDesc('number')->paginate(25);

        return ApiResponse::success($page->getCollection()->map(fn (SpatialAnalysisVersion $v) => SpatialAnalysisResource::result($v))->all(), meta: ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]);
    }

    /** GET /spatial-analyses/{analysis}/versions/{number}/compare?with=: with the one before, unless another is named. */
    public function compare(Request $request, SpatialAnalysis $analysis, int $number, VersionCompare $compare): JsonResponse
    {
        $with = $request->validate(['with' => ['nullable', 'integer', 'min:1']])['with'] ?? $analysis->versions()->where('number', '<', $number)->max('number');
        $with === null && abort(404);

        return ApiResponse::success($compare->between($this->version($analysis, (int) $with), $this->version($analysis, $number)));
    }

    /** GET /spatial-analyses/{analysis}/history */
    public function history(Request $request, SpatialAnalysis $analysis): JsonResponse
    {
        $this->access()->seesInternal($analysis->project_id) || $this->access()->refuse($analysis->project_id);
        $request->validate(['page' => ['integer', 'min:1']]);

        return ApiResponse::paginated(ActivityLog::query()->with('user:id,name')->where('subject_type', $analysis->getMorphClass())->where('subject_id', $analysis->id)->latest('id')->paginate(20), OrganizationActivityResource::class);
    }

    /** NULL: the shown one. Viewers get none that was made from results nobody approved. */
    private function version(SpatialAnalysis $analysis, ?int $number): SpatialAnalysisVersion
    {
        $version = $analysis->versions()->with('creator:id,name')->when($number === null, fn ($q) => $q->whereKey($analysis->current_version_id), fn ($q) => $q->where('number', $number))->firstOrFail();
        abort_if($version->isPreliminary() && ! $this->access()->seesInternal($analysis->project_id), 404);

        return $version;
    }

    private function requireWork(Project $project): void
    {
        $access = $this->access();
        $stopped = $access->stoppedAs($project->id);
        $stopped === null || throw ApiException::conflict(ProjectAccess::readOnly($stopped));
        $access->worksIn($project->id) && $access->may('gis.analyze') || $access->refuse($project->id);
    }

    private function mayCreate(?Project $project): bool
    {
        $access = $this->access();
        $open = fn (int $id) => $access->worksIn($id) && $access->stoppedAs($id) === null;

        return $access->may('gis.analyze') && ($project !== null ? $open($project->id) : Project::query()->visibleTo($this->user())->pluck('id')->contains($open));
    }

    /** 202 while it is calculated, with the address that says how far it is. */
    private function accepted(Request $request, SpatialAnalysis $analysis, string $message): JsonResponse
    {
        $this->access(fresh: true);
        $detail = SpatialAnalysisResource::detail($request, $analysis);

        return ApiResponse::success([...$detail, 'status_url' => route('api.v1.spatial-analyses.status', $analysis, absolute: false)], $message, $detail['state'] === 'updating' ? 202 : 200);
    }

    private function detail(Request $request, SpatialAnalysis $analysis, string $message): JsonResponse
    {
        $this->access(fresh: true);

        return ApiResponse::success(SpatialAnalysisResource::detail($request, $analysis), $message);
    }
}
