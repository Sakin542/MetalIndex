<?php

namespace App\Services\Spatial;

use App\Enums\SpatialKind;
use App\Exceptions\ApiException;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Support\Csv;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One version of an analysis as files. Only what was saved with it is used. */
class SpatialFiles
{
    private const NOTICE = 'Research result, not an official declaration.';

    public function __construct(private readonly Worker $worker, private readonly SpatialMethodText $text) {}

    /** Every site with its value and what was calculated for it. */
    public function sites(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): StreamedResponse
    {
        $rows = $this->rows($analysis, $version);

        return Csv::download($this->name($analysis, $version, 'csv'), array_keys($rows[0]), array_map(array_values(...), $rows));
    }

    /** Rings, zones or contour levels as a table. */
    public function areas(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): StreamedResponse
    {
        $rows = array_map(fn (array $row) => array_map(fn ($v) => is_array($v) ? implode('; ', $v) : $v, $row[1]), $this->shapes($analysis, $version));
        $rows === [] && throw ApiException::unprocessable('This analysis has no areas.');

        return Csv::download($this->name($analysis, $version, 'csv', '-areas'), array_keys($rows[0]), array_map(array_values(...), $rows));
    }

    public function geojson(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): StreamedResponse
    {
        $features = array_map(fn (array $row) => ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [$row['longitude'], $row['latitude']]], 'properties' => ['layer' => 'site', ...array_diff_key($row, ['latitude' => 0, 'longitude' => 0])]], $this->rows($analysis, $version));
        foreach ($this->shapes($analysis, $version) as [$geometry, $properties]) {
            $geometry === null || $features[] = ['type' => 'Feature', 'geometry' => $geometry, 'properties' => $properties];
        }
        $about = ['name' => $analysis->name, 'version' => $version->number, 'calculated_at' => $version->created_at->toIso8601String(), 'status' => $version->isPreliminary() ? 'PRELIMINARY: uses results that are not approved' : 'approved results only',
            'method' => $this->text->of($analysis, $version), 'notes' => $version->data['notes'], 'notice' => self::NOTICE, 'sources' => array_values(array_map(fn (array $l) => array_intersect_key($l, array_flip(['name', 'source', 'license', 'attribution', 'data_date'])), $version->data['layers']))];

        return $this->send($this->name($analysis, $version, 'geojson'), 'application/geo+json', json_encode(['type' => 'FeatureCollection', 'metadata' => $about, 'features' => $features], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** The surface with its bands: value, standard error, distance to the nearest site, chance above the limit. */
    public function geotiff(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): BinaryFileResponse
    {
        $grid = $version->result['grid'] ?? throw ApiException::unprocessable('This analysis has no surface.');
        $path = tempnam(sys_get_temp_dir(), 'spatial');
        try {
            $this->worker->run(['task' => 'geotiff', 'centre' => $version->data['projection']['centre'], 'seed' => 0, 'points' => ['lng' => [], 'lat' => [], 'value' => []], 'settings' => (object) [], 'grid' => $grid, 'path' => $path, 'tags' => [
                'TITLE' => $analysis->name, 'VERSION' => (string) $version->number, 'UNIT' => (string) $version->data['unit'], 'STATUS' => $version->isPreliminary() ? 'PRELIMINARY' : 'Approved results', 'METHOD' => $this->text->of($analysis, $version), 'NOTICE' => self::NOTICE,
            ]]);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return response()->download($path, $this->name($analysis, $version, 'tif'), ['Content-Type' => 'image/tiff'])->deleteFileAfterSend();
    }

    public function method(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): StreamedResponse
    {
        return $this->send($this->name($analysis, $version, 'txt', '-method'), 'text/plain; charset=utf-8', $this->text->of($analysis, $version)."\n");
    }

    /** @return list<array<string, mixed>> */
    private function rows(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): array
    {
        ['subject' => $subject, 'unit' => $unit, 'environment' => $environment, 'limit' => $limit] = $version->data;
        $result = $version->result;
        $kinds = ['none' => 'Not significant', 'hot' => 'Hotspot', 'cold' => 'Coldspot', 'high_high' => 'High among high', 'low_low' => 'Low among low', 'high_low' => 'High among low', 'low_high' => 'Low among high'];
        $rows = [];
        foreach ($version->inputs as $i => $site) {
            $own = match (true) {
                isset($result['classes']) => ['class' => self::className($result['classes'][$i], $result['breaks'], $limit)],
                isset($result['kinds']) => [$result['statistic'] === 'gi' ? 'z_score' : 'local_moran_i' => $result['index'][$i], 'p' => $result['p'][$i], 'p_corrected' => $result['p_corrected'][$i], 'neighbours' => $result['neighbours'][$i], 'result' => $kinds[$result['kinds'][$i]]],
                isset($result['rings']) => ['distance_m' => $result['distances'][$i], 'ring_up_to_m' => collect($result['rings'])->first(fn (array $r) => $result['distances'][$i] <= $r['to'])['to'] ?? null],
                isset($result['targets']) => array_merge(...array_map(fn (array $t) => ["{$t['key']}_m" => $t['metres'][$i], "{$t['key']}_name" => $t['names'][$i]], $result['targets']), ...[['nearest_site_m' => $result['neighbours']['metres'][$i] ?? null]]),
                isset($result['validation']) => ['predicted_without_it' => $result['validation'][$result['method']]['predicted'][$i] ?? null, ...(isset($result['zones']) ? ['measured_zone' => self::zoneOf($site['value'], $limit)] : [])],
                default => [],
            };
            $rows[] = [
                'site_id' => $site['id'], 'site_code' => $site['code'], 'site_name' => $site['name'], 'latitude' => $site['lat'], 'longitude' => $site['lng'], 'measured' => $subject['symbol'], 'value' => $site['value'], 'unit' => $unit,
                'below_detection_limit' => $site['below'] ? 'yes' : 'no', 'samples' => $site['n'], 'last_sample' => $site['date'], 'environment' => $environment, 'data_status' => $version->isPreliminary() ? 'PRELIMINARY' : 'approved', ...$own,
            ];
        }

        return $rows;
    }

    /** @return list<array{array<string, mixed>|null, array<string, mixed>}> shape and properties */
    private function shapes(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): array
    {
        $result = $version->result;
        $limit = $version->data['limit'];
        $status = ['data_status' => $version->isPreliminary() ? 'PRELIMINARY' : 'approved'];

        return match ($analysis->kind) {
            SpatialKind::Buffers => array_map(fn (array $r) => [$r['geometry'], ['layer' => 'ring', 'from_m' => $r['from'], 'to_m' => $r['to'], 'km2' => $r['km2'], 'sites' => $r['count'], 'mean' => $r['mean'] ?? null, 'median' => $r['median'] ?? null, 'max' => $r['max'] ?? null, 'share_above_limit' => $r['share_above'] ?? null,
                'land_use' => array_map(fn (array $l) => "{$l['class']} {$l['km2']} km2", $r['land_use'] ?? []), ...$status]], $result['rings']),
            SpatialKind::Contours => [
                ...array_map(fn (array $l) => [$l['geometry'], ['layer' => 'contour', 'level' => $l['level'], 'from' => null, 'to' => null, 'unit' => $version->data['unit'], ...$status]], $result['contours']['lines']),
                ...array_map(fn (array $b) => [$b['geometry'], ['layer' => 'band', 'level' => null, 'from' => $b['from'], 'to' => $b['to'], 'unit' => $version->data['unit'], ...$status]], $result['contours']['bands']),
            ],
            SpatialKind::Zones => isset($result['zones']) ? array_map(fn (array $z) => [$z['geometry'], ['layer' => 'zone', 'zone' => $limit['labels'][$z['class']], 'basis' => 'Estimated', 'km2' => $z['km2'], 'share_of_study_area' => $z['share_of_area'], 'sites_inside' => $z['sites_inside'], 'sites_inside_measured_in_zone' => $z['sites_agree'],
                'areas' => array_map(fn (array $a) => "{$a['name']} ({$a['level']}) {$a['km2']} km2", $z['areas']), ...$status]], $result['zones']) : [],
            default => [],
        };
    }

    public static function className(int $class, array $breaks, ?array $limit): string
    {
        return $limit !== null && $limit['values'] == $breaks ? $limit['labels'][$class] : match (true) {
            $breaks === [] => 'All values', $class === 0 => 'Up to '.$breaks[0], $class === count($breaks) => 'Above '.end($breaks), default => "Above {$breaks[$class - 1]}, up to {$breaks[$class]}",
        };
    }

    private static function zoneOf(float $value, array $limit): string
    {
        return $limit['labels'][count(array_filter($limit['values'], fn ($end) => $value > $end))];
    }

    private function name(SpatialAnalysis $analysis, SpatialAnalysisVersion $version, string $type, string $more = ''): string
    {
        return (Str::slug($analysis->name) ?: 'analysis')."-v{$version->number}{$more}".($version->isPreliminary() ? '-preliminary' : '').".{$type}";
    }

    private function send(string $name, string $type, string $text): StreamedResponse
    {
        return response()->streamDownload(fn () => print ($text), $name, ['Content-Type' => $type]);
    }
}
