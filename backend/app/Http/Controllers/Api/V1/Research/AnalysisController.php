<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums\AnalysisType;
use App\Http\Responses\ApiResponse;
use App\Models\Analysis;
use App\Models\AnalysisVersion;
use App\Models\Project;
use App\Models\Standard;
use App\Services\Access\ActivityLogger;
use App\Services\Research\AnalysisRunner;
use App\Services\Research\Concentrations;
use App\Services\Research\Statistics;
use App\Support\Research\ResearchModules;
use App\Support\Research\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Statistics, predictions, pollution indices and maps, all from approved results. */
class AnalysisController extends ResearchController
{
    private const TYPES = ['descriptive_statistics', 'correlation', 'trend', 'regression', 'spatial'];

    public function __construct(ActivityLogger $activity, private readonly AnalysisRunner $runner, private readonly Concentrations $concentrations)
    {
        parent::__construct($activity);
    }

    /** POST /analyses */
    public function store(Request $request): JsonResponse
    {
        $values = $request->validate([
            'project_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'analysis_type' => ['required', Rule::in(self::TYPES)], 'medium' => ['required', Rule::in(array_keys(Concentrations::UNIT))],
            'metal' => ['nullable', 'required_if:analysis_type,trend,regression,spatial', 'string', Rule::exists('heavy_metals', 'symbol')],
            'group_by' => ['nullable', Rule::in(Statistics::GROUPS)], 'horizon_days' => ['nullable', 'required_if:analysis_type,regression', 'integer', 'between:1,3650'],
        ]);

        return $this->start($request, $values['analysis_type'], $values, ['medium' => $values['medium'], 'metal' => $values['metal'] ?? null, 'group_by' => $values['group_by'] ?? 'none', 'horizon_days' => $values['horizon_days'] ?? null]);
    }

    /** POST /index-runs: every index that fits the medium, for every sample with approved results. */
    public function indices(Request $request): JsonResponse
    {
        $this->requirePermission('indices.calculate');
        $values = $request->validate([
            'project_id' => ['required', 'integer'], 'medium' => ['required', Rule::in(array_keys(Concentrations::UNIT))],
            'standard_id' => ['required', 'integer'], 'name' => ['nullable', 'string', 'max:255'],
        ]);
        $standard = Standard::query()->findOrFail($values['standard_id']); // shared, or of this organization
        $values['name'] ??= 'Pollution indices, '.now()->toDateString();

        return $this->start($request, 'pollution_index', $values, ['medium' => $values['medium'], 'standard_id' => $standard->id]);
    }

    /** POST /analyses/{id}/run: the same question again, with the results of today. */
    public function run(int $id): JsonResponse
    {
        $analysis = $this->find('analyses', $id);
        (new Workflow($this->access()))->authorize('run', $analysis);
        $version = $this->runner->run($analysis, $this->user());
        $this->log($analysis, 'run', new: ['version' => $version->version_number]);

        return ApiResponse::success($this->answer($analysis, $version), 'Calculated again.');
    }

    /** GET /compare: statistics side by side, without saving anything. */
    public function compare(Request $request): JsonResponse
    {
        $this->requireView('analyses.compare');
        $values = $request->validate([
            'medium' => ['required', Rule::in(array_keys(Concentrations::UNIT))], 'project_id' => ['nullable', 'integer'],
            'metal' => ['nullable', 'string', 'max:3'], 'group_by' => ['required', Rule::in(Statistics::GROUPS)],
        ]);
        $rows = $this->concentrations->approved($this->user(), $values['medium'], $values['project_id'] ?? null, $values['metal'] ?? null);

        return ApiResponse::success(['unit' => Concentrations::UNIT[$values['medium']], ...(Statistics::describe($rows, $values['group_by']) ?? ['groups' => []])]);
    }

    /** GET /gis */
    public function map(Request $request): JsonResponse
    {
        $this->requireView('gis.view');

        return ApiResponse::success($this->mapData($request));
    }

    /** GET /gis/export: GeoJSON for QGIS and ArcGIS. */
    public function exportMap(Request $request): StreamedResponse
    {
        $this->requirePermission('gis.export');
        $map = $this->mapData($request);
        $metal = $request->string('metal');
        $this->activity->log('research', 'gis_exported', "Exported the map of {$metal}");
        $features = array_map(fn (array $site) => [
            'type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [$site['longitude'], $site['latitude']]],
            'properties' => [...array_diff_key($site, ['latitude' => 0, 'longitude' => 0]), 'metal' => (string) $metal, 'unit' => $map['unit']],
        ], $map['sites']);

        return response()->streamDownload(function () use ($features) {
            echo json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR);
        }, "map-{$metal}.geojson", ['Content-Type' => 'application/geo+json']);
    }

    /** Output of the newest version, and the list of all. @return array<string, mixed> */
    public static function versions(Analysis $analysis): array
    {
        $versions = $analysis->versions()->with('creator:id,name')->get();

        return [
            'output' => $versions->last()?->output_snapshot, 'version' => $versions->last()?->version_number,
            'versions' => $versions->map(fn (AnalysisVersion $v) => ['version' => $v->version_number, 'created_at' => $v->created_at?->toIso8601String(), 'by' => $v->creator?->name, 'inputs' => $v->output_snapshot['inputs'] ?? null, 'output' => $v->output_snapshot])->all(),
        ];
    }

    /** @param  array<string, mixed>  $values  @param  array<string, mixed>  $parameters */
    private function start(Request $request, string $type, array $values, array $parameters): JsonResponse
    {
        $project = $this->workingProject($request);
        $analysis = new Analysis([
            'project_id' => $project->id, 'name' => $values['name'], 'description' => $values['description'] ?? null, 'analysis_type' => AnalysisType::from($type),
            'analysis_code' => ResearchModules::get('analyses')->nextCode(), 'analysis_parameters' => array_filter($parameters, fn ($v) => $v !== null), 'created_by' => $this->user()->id,
        ]);
        (new Workflow($this->access()))->authorize('run', $analysis);

        // Nothing is kept when there is nothing to calculate.
        $version = DB::transaction(function () use ($analysis) {
            $analysis->save();

            return $this->runner->run($analysis, $this->user());
        });
        $this->log($analysis, 'created', new: ['type' => $type]);

        return ApiResponse::created($this->answer($analysis, $version), 'Calculated.');
    }

    /** @return array<string, mixed> */
    private function answer(Analysis $analysis, AnalysisVersion $version): array
    {
        $output = $version->output_snapshot;
        $results = array_map(fn (array $r) => [
            'index' => ['code' => $r['code']], 'metal' => $r['metal'], 'result_value' => $r['value'], 'classification' => $r['class'], 'sample' => $r['sample'], 'site' => $r['site'],
        ], $analysis->analysis_type === AnalysisType::PollutionIndex ? $output['results'] : []);

        return [...$this->reload('analyses', $analysis), 'output' => $output, 'version' => $version->version_number, 'results' => $results];
    }

    /** @return array<string, mixed> */
    private function mapData(Request $request): array
    {
        $values = $request->validate([
            'metal' => ['required', 'string', 'max:3', Rule::exists('heavy_metals', 'symbol')], 'medium' => ['required', Rule::in(array_keys(Concentrations::UNIT))],
            'project_id' => ['nullable', 'integer'], 'standard_id' => ['nullable', 'integer'],
        ]);
        $standard = isset($values['standard_id']) ? Standard::query()->findOrFail($values['standard_id']) : null;

        return $this->concentrations->bySite($this->user(), $values['medium'], $values['metal'], $values['project_id'] ?? null, $standard);
    }
}
