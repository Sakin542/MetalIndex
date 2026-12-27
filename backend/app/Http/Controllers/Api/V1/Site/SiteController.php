<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Enums\SiteStatus;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Site\ListSitesRequest;
use App\Http\Requests\Site\SaveSiteRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Site\SiteResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Sites\SiteService;
use App\Support\Projects\ProjectAccess;
use App\Support\Sites\PlaceCheck;
use App\Support\Sites\SiteRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Sampling sites. The routes check the policy (RecordPolicy); SiteService holds the rules. */
class SiteController extends ResearchController
{
    private const MAX_POINTS = 1000;

    public function __construct(ActivityLogger $activity, private readonly SiteService $sites)
    {
        parent::__construct($activity);
    }

    /** GET /sites and /projects/{project}/sites */
    public function index(ListSitesRequest $request, ?Project $project = null): JsonResponse
    {
        $this->requireView('sampling_sites.view');
        $page = SiteResource::load($request->rows())->paginate($request->perPage());

        return ApiResponse::success(SiteResource::collection($page->getCollection())->resolve($request), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => $this->mayRegister($project),
        ]);
    }

    /** GET /sites/points: the same filters as the list, only what a small map needs. */
    public function points(ListSitesRequest $request): JsonResponse
    {
        $this->requireView('sampling_sites.view');
        $total = $request->rows()->count();
        $points = $request->rows()->with('cover:id,attachable_type,attachable_id,description')->limit(self::MAX_POINTS)->get(['id', 'site_code', 'site_name', 'site_type', 'site_status', 'latitude', 'longitude'])->map(fn (SamplingSite $site) => [
            'id' => $site->id, 'site_code' => $site->site_code, 'site_name' => $site->site_name, 'site_type' => $site->site_type->value, 'site_status' => $site->site_status->value,
            'latitude' => (float) $site->latitude, 'longitude' => (float) $site->longitude,
            'cover' => $site->cover === null ? null : ['id' => $site->cover->id, 'caption' => $site->cover->description],
        ]);

        return ApiResponse::success($points->all(), meta: ['total' => $total, 'shown' => $points->count()]);
    }

    /** GET /projects/{project}/sites/check?latitude=&longitude=&except=: reads what was typed and says what looks wrong. */
    public function check(Request $request, Project $project): JsonResponse
    {
        $this->requireView('sampling_sites.view');
        $rules = SiteRules::all(null);
        $values = validator(SiteRules::prepare($request->only(['latitude', 'longitude', 'except'])), ['latitude' => $rules['latitude'], 'longitude' => $rules['longitude'], 'except' => ['nullable', 'integer']], SiteRules::messages())->validate();

        return ApiResponse::success([
            'latitude' => (float) $values['latitude'], 'longitude' => (float) $values['longitude'],
            'warnings' => (new PlaceCheck($project))->warnings($values['latitude'], $values['longitude'], isset($values['except']) ? (int) $values['except'] : null),
        ]);
    }

    public function store(SaveSiteRequest $request, Project $project): JsonResponse
    {
        $site = $this->sites->register($request->user(), $project, $request->values(), $request->validated('depths') ?? []);

        return ApiResponse::created([...$this->detail($request, $site), 'warnings' => $this->warnings($site)], "Site {$site->site_code} registered.");
    }

    public function show(Request $request, SamplingSite $site): JsonResponse
    {
        return ApiResponse::success([...$this->detail($request, $site), 'warnings' => $this->warnings($site)]);
    }

    public function update(SaveSiteRequest $request, SamplingSite $site): JsonResponse
    {
        $depths = $request->has('depths') ? ($request->validated('depths') ?? []) : null;
        $site = $this->sites->update($request->user(), $site, $request->values(), $depths, (int) $request->validated('version'), $request->validated('reason'), $request->boolean('confirm_details'));

        return ApiResponse::success([...$this->detail($request, $site), 'warnings' => $this->warnings($site)], 'Site saved.');
    }

    public function archive(Request $request, SamplingSite $site): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return ApiResponse::success($this->detail($request, $this->sites->archive($request->user(), $site, $reason)), 'Site archived.');
    }

    public function restore(Request $request, SamplingSite $site): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->sites->restore($request->user(), $site)), 'Site restored.');
    }

    /** Permanently, and only a site without samples. The person types the site ID. */
    public function destroy(Request $request, SamplingSite $site): JsonResponse
    {
        $this->sites->delete($request->user(), $site, (string) $request->validate(['code' => ['required', 'string']])['code']);

        return ApiResponse::success(message: 'Site deleted.');
    }

    public function depths(Request $request, SamplingSite $site): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $site)['depths'], meta: ['version' => $site->version]);
    }

    /** PUT /sites/{site}/depths: the whole list. */
    public function saveDepths(Request $request, SamplingSite $site): JsonResponse
    {
        $rules = SiteRules::depths();
        $rules['depths'] = ['present', ...$rules['depths']];
        $values = $request->validate([...$rules, 'version' => ['required', 'integer']], SiteRules::messages(), SiteRules::attributes());
        $errors = SiteRules::depthErrors($values['depths'] ?? []);
        $errors === [] || throw ValidationException::withMessages($errors);

        return ApiResponse::success($this->detail($request, $this->sites->saveDepths($request->user(), $site, $values['depths'] ?? [], (int) $values['version'])), 'Depths saved.');
    }

    /** GET /sites/{site}/history */
    public function history(Request $request, SamplingSite $site): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);
        $internal = $this->access()->seesInternal($site->project_id);
        $page = ActivityLog::query()->with('user:id,name')->where('subject_type', $site->getMorphClass())->where('subject_id', $site->getKey())
            ->when(! $internal, fn ($q) => $q->whereNotLike('action', 'site_internal_%'))->latest('id')->paginate(20);
        // How to get there is not for viewers, in the old and new values as well.
        $internal || $page->getCollection()->each(fn (ActivityLog $entry) => $entry->forceFill([
            'old_values' => $this->withoutInternal($entry->old_values), 'new_values' => $this->withoutInternal($entry->new_values),
        ]));

        return ApiResponse::paginated($page, OrganizationActivityResource::class);
    }

    private function withoutInternal(?array $values): ?array
    {
        return $values === null ? null : array_diff_key($values, ['access_directions' => 0]);
    }

    /** @return array<string, mixed> */
    private function detail(Request $request, SamplingSite $site): array
    {
        $this->access(fresh: true);

        return (new SiteResource(SiteResource::load(SamplingSite::query())->findOrFail($site->getKey())))->resolve($request);
    }

    /** @return list<array<string, mixed>> */
    private function warnings(SamplingSite $site): array
    {
        return $site->site_status === SiteStatus::Archived ? [] : (new PlaceCheck($site->project()->firstOrFail()))->warnings($site->latitude, $site->longitude, $site->id);
    }

    /** In this project; without one, in any project of the person. */
    private function mayRegister(?Project $project): bool
    {
        $access = $this->access();
        if (! $access->may('sampling_sites.create')) {
            return false;
        }
        $open = fn (int $id) => $access->worksIn($id) && $access->stoppedAs($id) === null;

        return $project !== null ? $open($project->id) : Project::query()->visibleTo($this->user())->pluck('id')->contains($open);
    }
}
