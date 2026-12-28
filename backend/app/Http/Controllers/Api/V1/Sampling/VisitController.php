<?php

namespace App\Http\Controllers\Api\V1\Sampling;

use App\Enums\VisitStatus;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Sampling\ListVisitsRequest;
use App\Http\Requests\Sampling\SaveVisitRequest;
use App\Http\Resources\Sampling\VisitResource;
use App\Http\Responses\ApiResponse;
use App\Models\SamplingPlan;
use App\Models\SamplingVisit;
use App\Services\Access\ActivityLogger;
use App\Services\Projects\ProjectPlan;
use App\Services\Sampling\Visits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Visits to the field: of one plan, and the schedule of all plans the person sees. */
class VisitController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly Visits $visits)
    {
        parent::__construct($activity);
    }

    /** GET /sampling-visits and /sampling-plans/{plan}/visits; $plan is named here so that the route loads it. */
    public function index(ListVisitsRequest $request, ProjectPlan $calendar, ?SamplingPlan $plan = null): JsonResponse
    {
        $this->requireView('sampling_plans.view');
        $page = $request->rows()->with(VisitResource::WITH)->paginate($request->perPage());

        return ApiResponse::success(VisitResource::rows($request, $page->getCollection()), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            'today' => $calendar->today(),
        ]);
    }

    public function store(SaveVisitRequest $request, SamplingPlan $plan): JsonResponse
    {
        $visits = $this->visits->create($request->user(), $plan, $request->validated());

        return ApiResponse::created($this->visitRows($request, $visits->pluck('id')->all()), $visits->count() === 1 ? 'Visit planned.' : "{$visits->count()} visits planned.");
    }

    public function update(SaveVisitRequest $request, SamplingPlan $plan, SamplingVisit $visit): JsonResponse
    {
        $visits = $this->visits->update($request->user(), $visit, $request->validated(), (int) $request->validated('version'), $request->validated('scope'));

        return ApiResponse::success($this->visitRows($request, $visits->pluck('id')->all()), $visits->count() === 1 ? 'Visit saved.' : "{$visits->count()} visits saved.");
    }

    /** PUT …/visits/{visit}/status {status, reason?, notes?, version} */
    public function report(Request $request, SamplingPlan $plan, SamplingVisit $visit): JsonResponse
    {
        $values = $request->validate(['status' => ['required', Rule::enum(VisitStatus::class)], 'reason' => ['nullable', 'string', 'max:500'], 'notes' => ['nullable', 'string', 'max:5000'], 'version' => ['required', 'integer']]);
        $visit = $this->visits->report($request->user(), $visit, VisitStatus::from($values['status']), $values['reason'] ?? null, $values['notes'] ?? null, (int) $values['version']);

        return ApiResponse::success($this->visitRows($request, [$visit->id])[0], 'Visit saved.');
    }

    /** @param  list<int>  $ids  @return list<array<string, mixed>> */
    private function visitRows(Request $request, array $ids): array
    {
        $this->access(fresh: true);

        return VisitResource::rows($request, SamplingVisit::query()->with(VisitResource::WITH)->whereKey($ids)->orderBy('start_date')->orderBy('id')->get());
    }
}
