<?php

namespace App\Http\Controllers\Api\V1\Map;

use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\MapView;
use App\Models\Project;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saved views: everybody has their own; managers share them with their project. A view only
 * holds a position, layers and filters. What it shows is asked for again by whoever opens it.
 */
class MapViewController extends ResearchController
{
    private const MAX = 50;

    /** GET /map/views?project_id=: without a project, those of the organization map. */
    public function index(Request $request): JsonResponse
    {
        $this->requireView('gis.view');
        $project = $request->validate(['project_id' => ['nullable', 'integer']])['project_id'] ?? null;
        $views = MapView::query()->visibleTo($this->user())->with('user:id,name')->where('project_id', $project)->orderBy('name')->get();

        return ApiResponse::success($views->map($this->row(...))->all(), meta: ['can_share' => $project !== null && $this->mayShare((int) $project)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireView('gis.view');
        $values = $request->validate([...self::rules(), 'project_id' => ['nullable', 'integer']]);
        $project = isset($values['project_id']) ? Project::query()->visibleTo($this->user())->findOrFail($values['project_id']) : null;
        MapView::query()->where('user_id', $this->user()->getKey())->count() < self::MAX || throw ValidationException::withMessages(['name' => ['You have '.self::MAX.' saved views. Delete one first.']]);
        $view = (new MapView)->fill([...$values, 'user_id' => $this->user()->getKey(), 'project_id' => $project?->id, 'is_shared' => false]);
        $this->share($view, $request->boolean('is_shared'));
        $view->save();
        $view->is_shared && $this->logShared($view);

        return ApiResponse::created($this->row($view->load('user:id,name')), 'View saved.');
    }

    public function update(Request $request, MapView $view): JsonResponse
    {
        $view->user_id === $this->user()->getKey() || $this->manages($view) || $this->access()->refuse(null, 'Only the person who saved this view or a manager can change it.');
        $values = $request->validate(array_map(fn (array $rules) => ['sometimes', ...$rules], self::rules()));
        $was = $view->is_shared;
        $view->fill(array_diff_key($values, ['is_shared' => 0]));
        $request->has('is_shared') && $this->share($view, $request->boolean('is_shared'));
        $view->save();
        $was !== $view->is_shared && $this->logShared($view);

        return ApiResponse::success($this->row($view->load('user:id,name')), 'View saved.');
    }

    public function destroy(MapView $view): JsonResponse
    {
        $view->user_id === $this->user()->getKey() || $this->manages($view) || $this->access()->refuse(null, 'Only the person who saved this view or a manager can delete it.');
        $view->delete();

        return ApiResponse::success(message: 'View deleted.');
    }

    private static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'is_shared' => ['boolean'],
            // Only these keys are kept.
            'state' => ['required', 'array:latitude,longitude,zoom,base,layers,overlays,filters,group'],
            'state.latitude' => ['required', 'numeric', 'between:-90,90'], 'state.longitude' => ['required', 'numeric', 'between:-180,180'], 'state.zoom' => ['required', 'numeric', 'between:0,22'],
            'state.base' => ['nullable', 'string', 'max:20'], 'state.group' => ['nullable', 'boolean'],
            'state.layers' => ['present', 'array', 'list', 'max:60'], 'state.layers.*' => ['array:id,opacity'], 'state.layers.*.id' => ['required', 'integer'], 'state.layers.*.opacity' => ['required', 'numeric', 'between:0,1'],
            'state.overlays' => ['nullable', 'array', 'list', 'max:10'], 'state.overlays.*' => [Rule::in(['study_areas', 'points', 'strata', 'exclusions'])],
            'state.filters' => ['nullable', 'array:project_id,site_type,site_status,from,to,admin_area,drawn,search'],
            'state.filters.project_id' => ['nullable', 'integer'], 'state.filters.site_type' => ['nullable', Rule::enum(SiteType::class)], 'state.filters.site_status' => ['nullable', Rule::enum(SiteStatus::class)],
            'state.filters.from' => ['nullable', 'date_format:Y-m-d'], 'state.filters.to' => ['nullable', 'date_format:Y-m-d'],
            'state.filters.admin_area' => ['nullable', 'string', 'max:80'], 'state.filters.drawn' => ['nullable', 'string', 'max:6000'], 'state.filters.search' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function share(MapView $view, bool $shared): void
    {
        if ($shared && ! $view->is_shared) {
            $view->project_id !== null || throw ValidationException::withMessages(['is_shared' => ['Only a view of a project can be shared.']]);
            $this->mayShare($view->project_id) || $this->access()->refuse($view->project_id, 'Only managers of the project can share a view.');
        }
        $view->is_shared = $shared;
    }

    private function mayShare(int $project): bool
    {
        return ProjectAccess::for($this->user())->stoppedAs($project) === null && $this->access()->manages($project) && $this->access()->may('gis.layers.manage');
    }

    private function manages(MapView $view): bool
    {
        return $view->is_shared && $view->project_id !== null && $this->mayShare($view->project_id);
    }

    private function logShared(MapView $view): void
    {
        $this->activity->log('map', $view->is_shared ? 'map_view_shared' : 'map_view_unshared', "Map view {$view->name} ".($view->is_shared ? 'shared with the project' : 'is private again'), $view);
    }

    private function row(MapView $view): array
    {
        $own = $view->user_id === $this->user()->getKey();

        return [...$view->only(['id', 'name', 'project_id', 'is_shared', 'state']), 'owner' => $view->user->name, 'is_own' => $own, 'can_change' => $own || $this->manages($view)];
    }
}
