<?php

namespace App\Services\Spatial;

use App\Enums\SampleType;
use App\Enums\SpatialKind;
use App\Exceptions\ApiException;
use App\Models\HeavyMetal;
use App\Models\PollutionIndex;
use App\Models\ProjectStudyArea;
use App\Models\SamplingPlan;
use App\Support\Spatial\AnalysisSettings;
use App\Support\Spatial\SpatialLayerKeys;
use Closure;

/** From saved filters and settings to a result: reads the data, gives it to the worker, and notes what was used. */
class Calculation
{
    public function __construct(private readonly SpatialData $data, private readonly SpatialLimits $limits, private readonly SpatialShapes $shapes, private readonly Worker $worker) {}

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $settings
     * @param  Closure(int): void|null  $progress
     * @return array{data: array<string, mixed>, inputs: list<array<string, mixed>>, result: array<string, mixed>, software: array<string, string>, sites_count: int, results_count: int}
     */
    public function run(int $projectId, SpatialKind $kind, array $filters, array $settings, int $seed, ?Closure $progress = null): array
    {
        $surface = $kind->hasSurface() && ($settings['surface'] ?? true);
        $read = $this->data->read($projectId, $filters, combine: $surface);
        $sites = $read['sites'];
        $sites === [] && throw ApiException::unprocessable('There are no results for this choice.');
        $this->requireAgreement($read['mixes'], $filters['accepted']);
        $limit = $this->limits->resolve($settings['limit'] ?? null, $filters);
        $area = $surface ? ProjectStudyArea::query()->where('project_id', $projectId)->value('boundary') : null;
        $layers = $notes = [];
        $job = [
            'task' => $kind === SpatialKind::Zones && ! $surface ? 'distribution' : $kind->value, 'centre' => $centre = self::centre($sites, $area), 'seed' => $seed, 'area' => $area,
            'points' => ['lng' => array_column($sites, 'lng'), 'lat' => array_column($sites, 'lat'), 'value' => array_column($sites, 'value')],
            'settings' => [...$settings, 'limit' => $limit['values'][0] ?? null, 'breaks' => $limit['values'] ?? null, 'least' => (int) config('spatial.least_sites')],
        ];
        match (true) {
            $kind === SpatialKind::Distribution => ($settings['classes'] === 'limits') && $job['settings']['classes'] = 'given',
            $kind === SpatialKind::Zones && ! $surface => $job['settings'] = [...$job['settings'], 'classes' => 'given', 'class_count' => 2, 'weights' => ['type' => 'distance', 'distance' => null, 'neighbours' => 8]],
            $kind === SpatialKind::Contours => $job['settings']['contours'] = [...$settings['contours'], 'levels' => $settings['contours']['levels'] === 'limits' ? 'given' : $settings['contours']['levels'], 'breaks' => $limit['values'] ?? null],
            $kind === SpatialKind::Buffers => $this->buffers($job, $projectId, $settings, $sites, $layers, $notes),
            $kind === SpatialKind::Distance => $this->targets($job, $projectId, $settings, $sites, $layers, $notes),
            $kind === SpatialKind::Zones => $this->districts($job, $projectId, $sites, $area, $layers),
            default => null,
        };
        if (count($sites) < config('spatial.few_sites') && ($kind === SpatialKind::Hotspots || $surface)) {
            $notes[] = 'Only '.count($sites).' sites: the result is uncertain. '.config('spatial.few_sites').' or more are better.';
        }
        ['result' => $result, 'software' => $software] = $this->worker->run($job, $progress);
        if ($kind === SpatialKind::Buffers && $settings['around'] === 'sites') {
            $result['source_sites'] = array_map(fn (int $i) => $sites[$i]['id'], $job['source_sites']);
        }

        return [
            'result' => $result, 'software' => ['application' => config('metalindex.version'), ...$software], 'inputs' => $sites, 'sites_count' => count($sites), 'results_count' => $read['counts']['results'],
            'data' => [
                'subject' => $this->subject($filters), 'environment' => SampleType::from($filters['environment'])->label(), 'unit' => $read['unit'], 'limit' => $limit, 'counts' => $read['counts'], 'found' => $read['found'],
                'mixes' => $read['mixes'], 'notes' => [...$read['notes'], ...$notes, ...($result['notes'] ?? [])], 'outliers' => $read['outliers'], 'layers' => $layers,
                'projection' => ['name' => 'Lambert azimuthal equal-area (WGS 84)', 'centre' => $centre], 'area' => $surface ? ($area === null ? 'hull' : 'study_area') : null,
            ],
        ];
    }

    /** Refuses before anything is saved or queued what can be known without calculating. */
    public function verify(int $projectId, SpatialKind $kind, array $filters, array $settings): void
    {
        $filters['plan_id'] === null || SamplingPlan::query()->where('project_id', $projectId)->whereKey($filters['plan_id'])->exists() || throw ApiException::unprocessable('Validation failed', ['filters.plan_id' => ['Choose a sampling plan of this project.']]);
        $filters['index_id'] === null || PollutionIndex::query()->whereKey($filters['index_id'])->exists() || throw ApiException::unprocessable('Validation failed', ['filters.index_id' => ['Choose an index.']]);
        $read = $this->data->read($projectId, $filters, combine: $kind->hasSurface() && ($settings['surface'] ?? true));
        $read['sites'] === [] && throw ApiException::unprocessable('There are no results for this choice.');
        $this->requireAgreement($read['mixes'], $filters['accepted']);
        $this->limits->resolve($settings['limit'] ?? null, $filters);
        $known = null;
        foreach (AnalysisSettings::layers($kind, $settings) as $key) {
            in_array($key, $known ??= array_column($this->shapes->options($projectId), 'key'), true) || throw ApiException::unprocessable('There is no map layer for "'.SpatialLayerKeys::label($key).'" yet, or it was archived.');
        }
    }

    /** What the person sees before running: numbers, warnings, and suggested settings. @return array<string, mixed> */
    public function check(int $projectId, SpatialKind $kind, array $filters): array
    {
        $read = $this->data->read($projectId, $filters, combine: $kind->hasSurface());
        $sites = $read['sites'];
        $values = array_column($sites, 'value');
        $suggested = count($sites) < 2 ? [] : $this->worker->run([
            'task' => 'suggest', 'centre' => self::centre($sites, $area = ProjectStudyArea::query()->where('project_id', $projectId)->value('boundary')), 'seed' => 0, 'area' => $area, 'settings' => (object) [],
            'points' => ['lng' => array_column($sites, 'lng'), 'lat' => array_column($sites, 'lat'), 'value' => $values],
        ])['result'];
        $least = $kind === SpatialKind::Hotspots || $kind->hasSurface() ? (int) config('spatial.least_sites') : 1;

        return [
            'counts' => $read['counts'], 'unit' => $read['unit'], 'found' => $read['found'], 'mixes' => $read['mixes'], 'notes' => $read['notes'], 'suggested' => $suggested === [] ? null : $suggested,
            'outliers' => array_values(array_map(fn (array $s) => ['site_id' => $s['id'], 'name' => $s['name'], 'value' => $s['value']], array_filter($sites, fn (array $s) => in_array($s['id'], $read['outliers'], true)))),
            'sites' => array_map(fn (array $s) => ['id' => $s['id'], 'name' => $s['name'], 'code' => $s['code'], 'value' => $s['value'], 'below' => $s['below']], array_slice($sites, 0, 1000)),
            'needs' => $least, 'enough' => count($sites) >= $least, 'few' => count($sites) < config('spatial.few_sites') && $least > 1, 'has_area' => ProjectStudyArea::query()->where('project_id', $projectId)->whereNotNull('boundary')->exists(),
        ];
    }

    /** @param  list<array{code: string, message: string}>  $mixes  @param  list<string>  $accepted */
    public function requireAgreement(array $mixes, array $accepted): void
    {
        $open = array_values(array_filter($mixes, fn (array $m) => ! in_array($m['code'], $accepted, true)));
        $open === [] || throw new ApiException('These results should not be used together without a decision: '.implode(' ', array_column($open, 'message')).' Agree to it in the settings, or choose fewer results.', 409, errorCode: 'needs_agreement');
    }

    /** @param  list<array<string, mixed>>  $sites */
    private function buffers(array &$job, int $projectId, array $settings, array $sites, array &$layers, array &$notes): void
    {
        $reach = max($settings['rings']);
        if ($settings['around'] === 'sites') {
            $job['source_sites'] = array_keys(array_filter($sites, fn (array $s) => array_intersect($s['site_ids'], $settings['site_ids']) !== []));
            $job['source_sites'] === [] && throw ApiException::unprocessable('None of the chosen sites has a result for this choice.');
        } elseif ($settings['around'] !== 'drawn') {
            // Far enough to know the distance of every site, near enough to stay quick.
            $found = $this->layer($settings['around'], $projectId, $sites, max($reach * 2, 5000));
            $layers[$settings['around']] = $found['source'];
            $job['sources'] = $found['shapes'];
        }
        if ($settings['land_use']) {
            $land = $this->shapes->around('land_use', $projectId, $sites, $reach * 2);
            $land === null ? $notes[] = 'There is no land use layer, so the land use of the rings is not known.' : $layers['land_use'] = $land['source'];
            $job['land'] = $land['shapes'] ?? null;
        }
    }

    private function targets(array &$job, int $projectId, array $settings, array $sites, array &$layers, array &$notes): void
    {
        $job['targets'] = [];
        foreach ($settings['targets'] as $key) {
            $found = $this->layer($key, $projectId, $sites, $settings['search']);
            $layers[$key] = $found['source'];
            $job['targets'][] = ['key' => $key, 'shapes' => $found['shapes']];
        }
        $notes[] = 'Distances are straight lines. A relation between distance and concentration does not prove where the metal comes from.';
    }

    private function districts(array &$job, int $projectId, array $sites, ?array $area, array &$layers): void
    {
        $job['districts'] = [];
        $places = $area === null ? $sites : array_map(fn (array $p) => ['lng' => $p[0], 'lat' => $p[1]], self::corners($area));
        foreach (['admin_district' => 'District', 'admin_upazila' => 'Upazila'] as $code => $level) {
            $found = $this->shapes->around($code, $projectId, $places, 100);
            if ($found !== null) {
                $layers[$code] = $found['source'];
                array_push($job['districts'], ...array_map(fn (array $s) => [...$s, 'level' => $level], $found['shapes']));
            }
        }
    }

    private function layer(string $key, int $projectId, array $sites, float $metres): array
    {
        return $this->shapes->around($key, $projectId, $sites, $metres) ?? throw ApiException::unprocessable('There is no map layer for "'.SpatialLayerKeys::label($key).'" yet, or it was archived.');
    }

    /** @return array<string, mixed> */
    private function subject(array $filters): array
    {
        if ($filters['index_id'] !== null) {
            $index = PollutionIndex::query()->findOrFail($filters['index_id']);

            return ['type' => 'index', 'symbol' => $index->code, 'name' => $index->name.($filters['index_metal'] === null ? '' : " of {$filters['index_metal']}")];
        }
        $metal = HeavyMetal::query()->findOrFail($filters['metal_id']);

        return ['type' => 'metal', 'symbol' => $metal->symbol, 'name' => $metal->name];
    }

    /** The middle of the study area, or of the sites. @return array{float, float} */
    private static function centre(array $sites, ?array $area): array
    {
        $points = $area === null ? array_map(fn (array $s) => [$s['lng'], $s['lat']], $sites) : self::corners($area);
        $middle = fn (int $i) => round((min(array_column($points, $i)) + max(array_column($points, $i))) / 2, 6);

        return [$middle(0), $middle(1)];
    }

    /** @return list<array{float, float}> */
    private static function corners(array $area): array
    {
        return array_merge(...array_map(fn (array $polygon) => $polygon[0], $area['type'] === 'Polygon' ? [$area['coordinates']] : $area['coordinates']));
    }
}
