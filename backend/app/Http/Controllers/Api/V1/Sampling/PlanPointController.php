<?php

namespace App\Http\Controllers\Api\V1\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\SiteType;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Resources\Sampling\PointResource;
use App\Http\Responses\ApiResponse;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Services\Access\ActivityLogger;
use App\Services\Sampling\PlanMap;
use App\Services\Sampling\PlanPoints;
use App\Support\CommonRules;
use App\Support\Sites\SiteRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The points of a plan: suggestions, decisions, and the sites made from them. */
class PlanPointController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly PlanPoints $points, private readonly PlanMap $map)
    {
        parent::__construct($activity);
    }

    /** GET /sampling-plans/{plan}/points */
    public function index(Request $request, SamplingPlan $plan): JsonResponse
    {
        $filters = $request->validate(['page' => ['integer', 'min:1'], 'per_page' => CommonRules::perPage(), 'status' => ['nullable', Rule::enum(PlanPointStatus::class)], 'stratum' => ['nullable', 'string', 'max:100']]);
        $page = $plan->points()->with(PointResource::WITH)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->when($filters['stratum'] ?? null, fn ($q, $stratum) => $q->where('stratum', $stratum))
            ->orderBy('id')->paginate((int) ($filters['per_page'] ?? 50));
        $near = $this->map->nearSites($plan, $page->getCollection());
        $rows = $page->getCollection()->map(function (SamplingPlanPoint $point) use ($request, $plan, $near) {
            // Generated points were checked when they were made.
            $warnings = $point->moved() || $point->origin->value !== 'generated'
                ? $this->map->place($plan, (float) $point->latitude, (float) $point->longitude, $this->map->place($plan, (float) $point->original_latitude, (float) $point->original_longitude)['stratum'])['warnings'] : [];

            return [...(new PointResource($point))->resolve($request), 'near_site' => $near[$point->id] ?? null, 'warnings' => $warnings];
        });

        return ApiResponse::success($rows->all(), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            'counts' => (object) $plan->points()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
        ]);
    }

    /** POST /sampling-plans/{plan}/points: one added by hand. */
    public function store(Request $request, SamplingPlan $plan): JsonResponse
    {
        $values = $this->place($request, ['is_background' => ['sometimes', 'boolean']]);
        [$point, $warnings] = $this->points->addManual($request->user(), $plan, $values['latitude'], $values['longitude'], $values['reason'], (bool) ($values['is_background'] ?? false));

        return ApiResponse::created($this->pointRow($request, $point, $warnings), "{$point->label} added.");
    }

    /** PUT …/points/{point}: {latitude, longitude, reason} moves it, {sampling_site_id} uses an existing site, {is_background} marks it. */
    public function update(Request $request, SamplingPlan $plan, SamplingPlanPoint $point): JsonResponse
    {
        if ($request->has('sampling_site_id')) {
            $site = $request->validate(['sampling_site_id' => ['required', 'integer']])['sampling_site_id'];

            return ApiResponse::success($this->pointRow($request, $this->points->useSite($request->user(), $plan, $point, (int) $site)), "{$point->label} uses the existing site.");
        }
        if ($request->has('is_background')) {
            $background = $request->validate(['is_background' => ['required', 'boolean']])['is_background'];

            return ApiResponse::success($this->pointRow($request, $this->points->markBackground($request->user(), $plan, $point, (bool) $background)), 'Saved.');
        }
        $values = $this->place($request);
        [$point, $warnings] = $this->points->move($request->user(), $plan, $point, $values['latitude'], $values['longitude'], $values['reason']);

        return ApiResponse::success($this->pointRow($request, $point, $warnings), "{$point->label} moved.");
    }

    /** POST …/points/{point}/replace {latitude, longitude, reason} */
    public function replace(Request $request, SamplingPlan $plan, SamplingPlanPoint $point): JsonResponse
    {
        $values = $this->place($request);
        [$new, $warnings] = $this->points->replace($request->user(), $plan, $point, $values['latitude'], $values['longitude'], $values['reason']);

        return ApiResponse::created($this->pointRow($request, $new, $warnings), "{$new->label} replaces {$point->label}.");
    }

    /** POST …/points/decide {action, points?, reason}: without points, all that have no decision. */
    public function decide(Request $request, SamplingPlan $plan): JsonResponse
    {
        $values = $request->validate([
            'action' => ['required', Rule::in(['accept', 'reject', 'reset'])], 'points' => ['nullable', 'required_unless:action,accept', 'array', 'list', 'min:1', 'max:5000'], 'points.*' => ['integer'],
            'reason' => ['nullable', 'required_if:action,reject', 'string', 'max:500'],
        ], ['reason.required_if' => 'Say why, e.g. no access.']);
        $count = $this->points->decide($request->user(), $plan, $values['action'], $values['points'] ?? null, $values['reason'] ?? null);

        return ApiResponse::success(['changed' => $count], $count === 1 ? '1 point changed.' : "{$count} points changed.");
    }

    /** POST …/points/suggest {count}: more points in the largest gaps. */
    public function suggest(Request $request, SamplingPlan $plan): JsonResponse
    {
        $added = $this->points->suggest($request->user(), $plan, (int) ($request->validate(['count' => ['sometimes', 'integer', 'between:1,5']])['count'] ?? 1));

        return ApiResponse::created(['added' => $added], $added === 1 ? '1 point suggested.' : "{$added} points suggested.");
    }

    /** POST /sampling-plans/{plan}/create-sites {site_type, type_description?}: call it again while `left` is above 0. */
    public function createSites(Request $request, SamplingPlan $plan): JsonResponse
    {
        $this->requirePermission('sampling_sites.create');
        $values = $request->validate(['site_type' => ['required', Rule::enum(SiteType::class)], 'type_description' => ['nullable', 'required_if:site_type,other', 'string', 'max:255']]);
        $result = $this->points->createSites($request->user(), $plan, SiteType::from($values['site_type']), $values['type_description'] ?? null);

        return ApiResponse::success($result, $result['created'] === 0 ? 'Every accepted point already has a site.' : "{$result['created']} sampling sites created.");
    }

    /** Coordinates may be typed as degrees, minutes and seconds. @param  array<string, mixed>  $more  @return array<string, mixed> */
    private function place(Request $request, array $more = []): array
    {
        $rules = SiteRules::all(null);

        return validator([...$request->all(), ...SiteRules::prepare($request->only(['latitude', 'longitude']))], ['latitude' => $rules['latitude'], 'longitude' => $rules['longitude'], 'reason' => ['required', 'string', 'max:450'], ...$more],
            [...SiteRules::messages(), 'reason.required' => 'Say why, e.g. no access.'])->validate();
    }

    /** @param  list<array{code: string, message: string}>  $warnings  @return array<string, mixed> */
    private function pointRow(Request $request, SamplingPlanPoint $point, array $warnings = []): array
    {
        return [...(new PointResource($point->load(PointResource::WITH)))->resolve($request), 'warnings' => $warnings];
    }
}
