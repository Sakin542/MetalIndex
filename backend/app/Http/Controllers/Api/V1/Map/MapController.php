<?php

namespace App\Http\Controllers\Api\V1\Map;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Site\ListSitesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Services\Map\LayerFeatures;
use App\Services\Map\MapOverlays;
use App\Services\Map\OwnSearch;
use App\Services\Map\Places\PlaceSearch;
use App\Services\Map\Places\PlaceSearchFailed;
use App\Services\Map\SiteMarkers;
use App\Services\Map\Surroundings;
use App\Support\Map\Box;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What the maps of a project and of the organization ask for. */
class MapController extends ResearchController
{
    /** GET /map/sites and /projects/{project}/map/sites?bbox=&zoom=&group=1, with the filters of the list of sites. */
    public function sites(ListSitesRequest $request, SiteMarkers $markers, ?Project $project = null): JsonResponse
    {
        $this->requireView('gis.view');
        $this->requireView('sampling_sites.view');
        $values = $request->validate(['bbox' => ['required'], 'zoom' => ['required', 'integer', 'between:0,22'], 'group' => ['nullable', 'boolean']]);
        $box = Box::parse($values['bbox']);
        $found = $markers->of($request->rows(), (int) $values['zoom'], ($box->south + $box->north) / 2, $request->boolean('group', true), $this->access()->may('samples.view') ? $request->samples() : null);

        return ApiResponse::success(['sites' => $found['sites'], 'clusters' => $found['clusters']], meta: ['total' => $found['total'], 'shown' => $found['shown'], 'truncated' => $found['truncated']]);
    }

    /** GET /map/extent and /projects/{project}/map/extent: where all sites that match lie, to start the map there. */
    public function extent(ListSitesRequest $request, ?Project $project = null): JsonResponse
    {
        $this->requireView('gis.view');
        $this->requireView('sampling_sites.view');
        $box = $request->rows()->reorder()->toBase()->select([])->selectRaw('COUNT(*) AS n, MIN(longitude) AS w, MIN(latitude) AS s, MAX(longitude) AS e, MAX(latitude) AS north')->first();

        return ApiResponse::success(['total' => (int) $box->n, 'bounds' => (int) $box->n === 0 ? null : array_map(floatval(...), [$box->w, $box->s, $box->e, $box->north])]);
    }

    /** GET /map/overlays and /projects/{project}/map/overlays */
    public function overlays(MapOverlays $overlays, ?Project $project = null): JsonResponse
    {
        $this->requireView('gis.view');
        $support = $this->access()->organization->support !== null;

        return ApiResponse::success($overlays->of($this->user(), $project, $support || $this->access()->may('sampling_plans.view')));
    }

    /** GET /map/search?q=&project_id=: only what is stored here, while somebody types. */
    public function search(Request $request, OwnSearch $search, PlaceSearch $places): JsonResponse
    {
        $this->requireView('gis.view');
        $values = $request->validate(['q' => ['required', 'string', 'max:100'], 'project_id' => ['nullable', 'integer']]);
        $project = isset($values['project_id']) ? Project::query()->visibleTo($this->user())->findOrFail($values['project_id']) : null;
        $support = $this->access()->organization->support !== null;

        return ApiResponse::success($search->find($this->user(), $values['q'], $project, $support || $this->access()->may('sampling_sites.view')), meta: ['outside_search' => $places->attribution() !== null]);
    }

    /** GET /map/places?q=: asks the outside service. Also for the public map, so nothing else is sent or used. */
    public function places(Request $request, PlaceSearch $places): JsonResponse
    {
        $text = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        try {
            return ApiResponse::success($places->find($text), meta: ['attribution' => $places->attribution()]);
        } catch (PlaceSearchFailed) {
            return ApiResponse::error('The place search does not answer. Your own sites and areas can still be searched.', 503);
        }
    }

    /** GET /map/areas?level=district&parent=30: for the filter by administrative area. */
    public function areas(Request $request, LayerFeatures $features): JsonResponse
    {
        $this->requireView('gis.view');
        $values = $request->validate(['level' => ['required', Rule::in(['division', 'district', 'upazila', 'union'])], 'parent' => ['nullable', 'string', 'max:40']]);
        $version = $features->areaVersions()["admin_{$values['level']}"] ?? null;
        $code = $values['level'] === 'union' ? 'source_id' : 'code';

        return ApiResponse::success($version === null ? [] : DB::table('map_features')->where('map_layer_version_id', $version)
            ->when($values['parent'] ?? null, fn ($q, $parent) => $q->where('parent_code', $parent))->orderBy('name')->limit(1000)->get([DB::raw("{$code} AS code"), 'name', 'name_bn', 'parent_code'])->all());
    }

    /** GET /map/areas/{area}: its outline and box, to show it and to go there. */
    public function area(string $area, LayerFeatures $features): JsonResponse
    {
        $this->requireView('gis.view');
        $id = $features->area($area) ?? abort(404);
        $row = DB::table('map_features')->where('id', $id)->first(['name', 'name_bn', 'west', 'south', 'east', 'north', DB::raw('COALESCE(mid, ST_AsGeoJSON(geom, 6)) AS shape')]);

        return ApiResponse::success(['id' => $area, 'name' => $row->name, 'name_bn' => $row->name_bn, 'bounds' => [$row->west, $row->south, $row->east, $row->north], 'geometry' => json_decode($row->shape)]);
    }

    /** GET /sites/{site}/surroundings?radius=1000 */
    public function surroundings(Request $request, SamplingSite $site, Surroundings $surroundings): JsonResponse
    {
        $this->requireView('gis.view');
        $radius = (int) ($request->validate(['radius' => ['nullable', 'integer', Rule::in(Surroundings::RADII)]])['radius'] ?? 1000);

        return ApiResponse::success($surroundings->of($site, $radius));
    }

    /** POST /map/exports: the picture is drawn in the browser; here it is only written down that it was made. */
    public function logExport(Request $request): JsonResponse
    {
        $this->requireView('gis.view');
        $values = $request->validate(['format' => ['required', Rule::in(['png', 'pdf'])], 'project_id' => ['nullable', 'integer']]);
        $project = isset($values['project_id']) ? Project::query()->visibleTo($this->user())->findOrFail($values['project_id']) : null;
        $this->activity->log('map', 'map_exported', 'Exported '.($project === null ? 'the organization map' : "the map of {$project->name}").' as '.strtoupper($values['format']), $project);

        return ApiResponse::success(message: 'Export recorded.');
    }
}
