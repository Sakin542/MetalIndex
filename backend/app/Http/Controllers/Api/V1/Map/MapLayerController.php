<?php

namespace App\Http\Controllers\Api\V1\Map;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Map\SaveLayerRequest;
use App\Http\Resources\MapLayerResource;
use App\Http\Responses\ApiResponse;
use App\Models\MapLayer;
use App\Models\Project;
use App\Services\Access\ActivityLogger;
use App\Services\Map\LayerFeatures;
use App\Services\Map\LayerUploads;
use App\Support\Map\Box;
use App\Support\Map\LandCover;
use App\Support\Map\SystemLayers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Map layers. {layer} is looked up among those the person sees, so another one answers 404. */
class MapLayerController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly LayerUploads $uploads)
    {
        parent::__construct($activity);
    }

    /** GET /map/layers (system layers and those of all own projects) and /projects/{project}/map/layers */
    public function index(Request $request, ?Project $project = null): JsonResponse
    {
        $this->requireView('gis.view');
        $archived = $request->boolean('archived');
        $layers = MapLayerResource::load(MapLayer::query())->visibleTo($this->user())
            ->when($project !== null, fn ($q) => $q->where(fn ($any) => $any->whereNull('organization_id')->orWhere('project_id', $project->id)))
            ->when(! $archived, fn ($q) => $q->whereNot('status', 'archived'))
            ->orderBy('position')->orderBy('name')->get();

        return ApiResponse::success(MapLayerResource::collection($layers)->resolve($request), meta: [
            'can_upload' => $project !== null && $this->access()->may('gis.layers.upload') && $this->access()->worksIn($project->id) && $this->access()->stoppedAs($project->id) === null,
            'limits' => ['upload_mb' => config('map.limits.upload_mb'), 'shapes' => config('map.limits.upload_shapes')],
        ]);
    }

    public function show(Request $request, MapLayer $layer): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $layer));
    }

    /** GET /map/layers/{layer}/features?bbox=west,south,east,north&zoom= */
    public function features(Request $request, MapLayer $layer, LayerFeatures $features): Response
    {
        $values = $request->validate(['bbox' => ['required', 'string', fn (string $name, mixed $value, \Closure $fail) => Box::parse($value) === null ? $fail('The part of the map is not valid.') : null], 'zoom' => ['required', 'integer', 'between:0,22'], 'v' => ['nullable', 'integer']]);
        $zoom = (int) $values['zoom'];
        $hidden = $zoom < $layer->min_zoom || $zoom > $layer->max_zoom;
        $found = $hidden || $layer->kind !== 'vector' || $layer->current_version_id === null
            ? ['json' => '{"type":"FeatureCollection","features":[]}', 'shown' => 0, 'truncated' => false]
            : $features->inBox($layer->currentVersion()->firstOrFail(), Box::parse($values['bbox']), $zoom, config('map.limits.features'));

        $body = '{"success":true,"message":"Request successful","data":'.$found['json'].',"meta":'.json_encode(['shown' => $found['shown'], 'truncated' => $found['truncated'], 'hidden_by_zoom' => $hidden, 'min_zoom' => $layer->min_zoom, 'version_id' => $layer->current_version_id]).'}';
        $response = response($body, 200, ['Content-Type' => 'application/json']);
        if (strlen($body) > 2000 && in_array('gzip', $request->getEncodings(), true)) {
            $response = response(gzencode($body, 5), 200, ['Content-Type' => 'application/json', 'Content-Encoding' => 'gzip']);
        }

        return $this->keep($response->header('Vary', 'Accept-Encoding'), $layer, isset($values['v']) ? (int) $values['v'] : null);
    }

    /** GET /map/layers/{layer}/tiles/{z}/{x}/{y}: a picture of a raster layer. */
    public function tile(Request $request, MapLayer $layer, int $z, int $x, int $y): Response
    {
        abort_unless($layer->kind === 'raster' && $layer->current_version_id !== null && $z >= $layer->min_zoom && $z <= 18 && $x < 2 ** $z && $y < 2 ** $z, 404);
        $colors = collect($layer->style['classes'])->mapWithKeys(fn (array $c) => [(int) $c['key'] => $c['color']])->all();
        $png = (new LandCover(config('map.data_path').DIRECTORY_SEPARATOR.SystemLayers::all()[$layer->code]['folder']))->tile($z, $x, $y, $colors);

        return $this->keep(response($png, 200, ['Content-Type' => 'image/png']), $layer, $request->integer('v') ?: null);
    }

    /** POST /projects/{project}/map/layers: a file and what is known about it; the answer is a draft. */
    public function store(SaveLayerRequest $request, Project $project): JsonResponse
    {
        $layer = $this->uploads->create($request->user(), $project, $request->values(), $request->file('file'));

        return ApiResponse::created($this->detail($request, $layer), 'File uploaded.');
    }

    public function update(SaveLayerRequest $request, MapLayer $layer): JsonResponse
    {
        $layer = $this->uploads->update($request->user(), $layer, $request->values(), (int) $request->validated('version'));

        return ApiResponse::success($this->detail($request, $layer), 'Layer saved.');
    }

    /** POST /map/layers/{layer}/file */
    public function replaceFile(Request $request, MapLayer $layer): JsonResponse
    {
        $request->validate(['file' => SaveLayerRequest::fileRules()], SaveLayerRequest::fileMessages());
        $this->uploads->replace($request->user(), $layer, $request->file('file'));

        return ApiResponse::success($this->detail($request, $layer), 'File uploaded.');
    }

    public function publish(Request $request, MapLayer $layer): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->uploads->publish($request->user(), $layer)), 'Layer published.');
    }

    public function archive(Request $request, MapLayer $layer): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->uploads->archive($request->user(), $layer)), 'Layer archived.');
    }

    public function restore(Request $request, MapLayer $layer): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->uploads->restore($request->user(), $layer)), 'Layer restored.');
    }

    public function destroy(Request $request, MapLayer $layer): JsonResponse
    {
        $this->uploads->discard($request->user(), $layer);

        return ApiResponse::success(message: 'Draft deleted.');
    }

    /** GET /system-map-layers: platform administrators, outside every organization. */
    public function system(Request $request): JsonResponse
    {
        return ApiResponse::success(MapLayerResource::collection(MapLayerResource::load(MapLayer::query())->orderBy('position')->get())->resolve($request));
    }

    /** PUT /system-map-layers/{code} {status}: shown to everybody, or to nobody. The data itself comes from the import command. */
    public function updateSystem(Request $request, string $code): JsonResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['published', 'archived'])]])['status'];
        $layer = MapLayer::query()->where('code', $code)->firstOrFail();
        $layer->current_version_id !== null || throw ValidationException::withMessages(['status' => ['This layer has no data yet. Import it first.']]);
        if ($layer->status !== $status) {
            $old = $layer->status;
            $layer->forceFill(['status' => $status])->save();
            $this->activity->log('map', "system_layer_{$status}", "System map layer {$layer->name}: {$status}", $layer, ['status' => $old], ['status' => $status]);
        }

        return ApiResponse::success((new MapLayerResource(MapLayerResource::load(MapLayer::query())->findOrFail($layer->id)))->resolve($request), 'Layer saved.');
    }

    private function detail(Request $request, MapLayer $layer): array
    {
        $this->access(fresh: true);

        return (new MapLayerResource(MapLayerResource::load(MapLayer::query())->findOrFail($layer->id)))->resolve($request);
    }

    /** The browser may keep shared shapes of exactly this version. Those of a project are asked for again every time. */
    private function keep(Response $response, MapLayer $layer, ?int $version): Response
    {
        if ($layer->isSystem() && $version === $layer->current_version_id) {
            $response->headers->set('Cache-Control', 'private, max-age=86400');
        }

        return $response;
    }
}
