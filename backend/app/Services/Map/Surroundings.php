<?php

namespace App\Services\Map;

use App\Models\MapLayer;
use App\Models\SamplingSite;
use App\Support\Map\Box;
use App\Support\Map\LandClasses;
use App\Support\Map\LandCover;
use App\Support\Map\SystemLayers;
use App\Support\Tenancy\TenantCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What lies around a site, from the map layers. Straight-line distances in metres on the
 * WGS 84 ellipsoid (MySQL ST_Distance), from the original shapes. It says nothing about
 * where a pollution comes from.
 *
 * "no_data" means that no layer covers the site. "none" means that a layer covers it and has nothing there.
 */
class Surroundings
{
    public const RADII = [500, 1000, 5000];

    /** Further away it says nothing about the site any more. */
    private const FAR_M = 100_000;

    /** key => [label, layer, classes or NULL for all] */
    private const NEAREST = [
        'river' => ['River', 'waterways', ['river', 'riverbank']], 'canal' => ['Canal, stream or drain', 'waterways', ['canal', 'stream', 'drain']],
        'lake' => ['Lake, pond or wetland', 'water_bodies', null], 'road' => ['Road', 'roads', ['highway', 'primary', 'secondary', 'tertiary', 'local']],
        'industrial' => ['Industrial area', 'industrial', null], 'farmland' => ['Farmland', 'farmland', null],
    ];

    private const LEVELS = ['admin_division' => 'Division', 'admin_district' => 'District', 'admin_upazila' => 'Upazila', 'admin_union' => 'Union'];

    /** @return array<string, mixed> */
    public function of(SamplingSite $site, int $radius): array
    {
        $layers = MapLayer::query()->with('currentVersion')->where('status', 'published')->whereNotNull('current_version_id')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('project_id', $site->project_id))->orderBy('position')->get();
        // Everybody who sees the site sees the same layers. A moved site or a new version gives another key.
        $key = 'surroundings:'.hash('sha256', json_encode([$site->latitude, $site->longitude, $radius, $layers->map->only(['id', 'current_version_id', 'version'])]));

        return TenantCache::remember($key, 86400 * 7, fn () => $this->measure((float) $site->longitude, (float) $site->latitude, $radius, $layers));
    }

    /** @param  Collection<int, MapLayer>  $layers */
    private function measure(float $lng, float $lat, int $radius, Collection $layers): array
    {
        $system = $layers->whereNull('organization_id')->keyBy('code');
        $country = $system['admin_country'] ?? null;
        $covered = $country !== null && $this->containing($country, $lng, $lat) !== null;

        $nearest = [];
        foreach (self::NEAREST as $key => [$label, $code, $classes]) {
            $layer = $system[$code] ?? null;
            $row = ['key' => $key, 'label' => $label, 'layer' => $layer === null ? null : self::source($layer), 'state' => 'no_data', 'distance_m' => null, 'name' => null, 'kind' => null, 'within' => null, 'inside' => null];
            if ($layer !== null && $covered) {
                $found = $this->within($layer, $lng, $lat, $radius, $classes);
                $first = $found[0] ?? $this->search($layer, $lng, $lat, $radius, $classes);
                $row = [...$row, 'state' => $first === null ? 'none' : 'found', 'distance_m' => $first === null ? null : round($first->metres, 1), 'name' => $first?->name, 'kind' => $first === null ? null : ($first->source_class ?? $first->class), 'within' => count($found), 'inside' => self::summary($found)];
            }
            $nearest[] = $row;
        }

        $cover = $system['land_cover'] ?? null;
        $file = $cover === null ? null : new LandCover(config('map.data_path').DIRECTORY_SEPARATOR.SystemLayers::all()['land_cover']['folder']);
        $class = $file?->at($lng, $lat);
        $use = $system['land_use'] ?? null;
        $useHere = $use !== null && $covered ? $this->containing($use, $lng, $lat) : null;
        $name = fn (int $value) => LandClasses::COVER[$value][0] ?? "Class {$value}";

        return [
            'radius_m' => $radius, 'covered' => $covered, 'measured_at' => now()->toIso8601String(),
            'areas' => array_map(function (string $code, string $label) use ($system, $lng, $lat) {
                $layer = $system[$code] ?? null;
                $area = $layer === null ? null : $this->containing($layer, $lng, $lat);

                return ['key' => substr($code, 6), 'label' => $label, 'state' => $area === null ? 'no_data' : 'found', 'name' => $area?->name, 'name_bn' => $area?->name_bn, 'code' => $area?->code, 'layer' => $layer === null ? null : self::source($layer)];
            }, array_keys(self::LEVELS), self::LEVELS),
            'land_use' => ['state' => match (true) {
                $useHere !== null => 'found', $use !== null && $covered => 'none', default => 'no_data'
            }, 'class' => $useHere === null ? null : LandClasses::ALL[$useHere->class][0] ?? $useHere->class, 'source_class' => $useHere?->source_class, 'layer' => $use === null ? null : self::source($use)],
            'land_cover' => ['state' => $class === null ? 'no_data' : 'found', 'class' => $class === null ? null : $name($class), 'layer' => $cover === null ? null : self::source($cover),
                'shares' => $class === null ? [] : collect($file->shares($lng, $lat, $radius))->map(fn (float $percent, int $value) => ['class' => $name($value), 'color' => LandClasses::COVER[$value][1] ?? '#999999', 'percent' => $percent])->values()->all()],
            'nearest' => $nearest,
            'project_layers' => $layers->whereNotNull('organization_id')->map(fn (MapLayer $layer) => $this->uploaded($layer, $lng, $lat, $radius))->values()->all(),
        ];
    }

    /** An uploaded layer covers the box around its shapes and nothing else. */
    private function uploaded(MapLayer $layer, float $lng, float $lat, int $radius): array
    {
        [$w, $s, $e, $n] = $layer->currentVersion->bounds;
        $box = Box::around($lng, $lat, $radius);
        $near = $box->west <= $e && $box->east >= $w && $box->south <= $n && $box->north >= $s;
        $found = $near ? $this->within($layer, $lng, $lat, $radius, null) : [];

        return [
            'name' => $layer->name, 'layer' => self::source($layer), 'state' => match (true) {
                $found !== [] => 'found', $lng >= $w && $lng <= $e && $lat >= $s && $lat <= $n => 'none', default => 'no_data'
            },
            'distance_m' => $found === [] ? null : round($found[0]->metres, 1), 'within' => $near ? count($found) : null, 'inside' => self::summary($found),
        ];
    }

    private function containing(MapLayer $layer, float $lng, float $lat): ?object
    {
        // Sorted here: MySQL runs out of sort memory on rows with the outline of a country.
        return collect(DB::select("SELECT name, name_bn, code, class, source_class, size FROM map_features FORCE INDEX (map_features_geom_spatial)
            WHERE map_layer_version_id = ? AND ST_Contains(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat'))", [$layer->current_version_id, "POINT({$lng} {$lat})"]))->sortBy('size')->first();
    }

    /** Everything that touches the circle, the nearest first. @param  list<string>|null  $classes  @return list<object> */
    private function within(MapLayer $layer, float $lng, float $lat, float $metres, ?array $classes): array
    {
        $only = $classes === null ? '' : 'AND class IN ('.implode(',', array_fill(0, count($classes), '?')).')';

        // The box finds candidates with the spatial index; the distance decides.
        $found = DB::select("SELECT name, class, source_class, ST_Distance(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) AS metres FROM map_features FORCE INDEX (map_features_geom_spatial)
            WHERE map_layer_version_id = ? {$only} AND MBRIntersects(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) HAVING metres <= ?",
            ["POINT({$lng} {$lat})", $layer->current_version_id, ...($classes ?? []), Box::around($lng, $lat, $metres * 1.01)->wkt(), $metres]);
        usort($found, fn (object $a, object $b) => $a->metres <=> $b->metres);

        return $found;
    }

    /** In growing circles until something is found. */
    private function search(MapLayer $layer, float $lng, float $lat, float $from, ?array $classes): ?object
    {
        for ($metres = $from * 3; $metres < self::FAR_M * 3; $metres *= 3) {
            $found = $this->within($layer, $lng, $lat, min($metres, self::FAR_M), $classes);
            if ($found !== []) {
                return $found[0];
            }
        }

        return null;
    }

    /** Each kind with its number and nearest one. @param  list<object>  $found  @return list<array<string, mixed>> */
    private static function summary(array $found): array
    {
        return collect($found)->groupBy(fn (object $f) => $f->source_class ?? $f->class ?? '')->map(fn (Collection $kind, string $name) => [
            'kind' => $name === '' ? null : $name, 'count' => $kind->count(), 'distance_m' => round($kind[0]->metres, 1),
            'names' => $kind->pluck('name')->filter()->unique()->take(5)->values()->all(),
        ])->sortBy('distance_m')->values()->all();
    }

    private static function source(MapLayer $layer): array
    {
        return [...$layer->only(['id', 'name', 'source', 'license', 'attribution']), 'data_date' => $layer->data_date, 'imported_at' => $layer->currentVersion->imported_at?->toDateString()];
    }
}
