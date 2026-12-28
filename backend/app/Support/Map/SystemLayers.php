<?php

namespace App\Support\Map;

use App\Models\MapLayer;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The shared layers: where each one comes from and how its source becomes shapes.
 * Only what the source says is stored. What no open source has (single factories, kinds of
 * industry, crops) has no layer or stays empty.
 */
final class SystemLayers
{
    /** Goes up when the way a source is read changes, so an unchanged file is imported again. */
    private const REVISION = 1;

    private const HDX = [
        'folder' => 'admin', 'source' => 'Bangladesh Bureau of Statistics (BBS) and OCHA, on the Humanitarian Data Exchange',
        'source_url' => 'https://data.humdata.org/dataset/cod-ab-bgd', 'license' => 'CC BY 3.0 IGO', 'license_url' => 'https://creativecommons.org/licenses/by/3.0/igo/',
        'attribution' => 'Boundaries: BBS, OCHA (CC BY 3.0 IGO)', 'data_date' => '2025-06',
        'resolution' => 'Not stated by the source',
        'limitations' => 'For orientation, not for legal boundaries. The source has no Bangla names.',
    ];

    private const OSM = [
        'folder' => 'osm', 'source' => 'OpenStreetMap contributors, prepared by Geofabrik GmbH',
        'source_url' => 'https://download.geofabrik.de/asia/bangladesh.html', 'license' => 'Open Database License (ODbL) 1.0', 'license_url' => 'https://opendatacommons.org/licenses/odbl/1-0/',
        'attribution' => '© OpenStreetMap contributors (ODbL)', 'resolution' => 'Drawn by volunteers, mostly from satellite pictures; no fixed scale',
    ];

    private const HYDRO = [
        'license' => 'HydroSHEDS License Agreement', 'license_url' => 'https://data.hydrosheds.org/file/technical-documentation/HydroSHEDS_TechDoc_v1_4.pdf',
        'attribution' => 'HydroSHEDS v1 © World Wildlife Fund, Inc. (2006-2022), used under license',
        'resolution' => '15 arc-seconds, about 500 m',
    ];

    private const HYDRO_LIMITS = 'Calculated from a height model, not surveyed. In flat land, as in most of Bangladesh, rivers and borders can be some kilometres off, and dikes, canals and pumps are not known to it. The data must not be passed on by itself.';

    /** Bangladesh and the land around it. */
    private const REGION = [87.5, 20.0, 93.2, 27.0];

    private const OSM_LIMITS = 'Mapped by volunteers: something that is missing here may exist on the ground. A database made from this layer must be shared under the same license.';

    /** @return array<string, array<string, mixed>> code => layer; imported in this order, because unions need upazilas */
    public static function all(): array
    {
        $lines = fn (string $color, array $classes = []) => ['color' => $color, 'classes' => $classes];
        $class = fn (string $key, string $label, string $color) => ['key' => $key, 'label' => $label, 'color' => $color];

        return [
            'admin_country' => [...self::HDX, 'name' => 'Country', 'category' => 'boundaries', 'min_zoom' => 0, 'style' => $lines('#3d3d3d'),
                'files' => ['bgd_admin0.geojson'], 'shapes' => self::admin(0)],
            'admin_division' => [...self::HDX, 'name' => 'Divisions', 'category' => 'boundaries', 'min_zoom' => 4, 'style' => $lines('#5b3f8c'),
                'files' => ['bgd_admin1.geojson'], 'shapes' => self::admin(1)],
            'admin_district' => [...self::HDX, 'name' => 'Districts', 'category' => 'boundaries', 'min_zoom' => 6, 'style' => $lines('#7a5bb0'),
                'files' => ['bgd_admin2.geojson'], 'shapes' => self::admin(2)],
            'admin_upazila' => [...self::HDX, 'name' => 'Upazilas', 'category' => 'boundaries', 'min_zoom' => 8, 'style' => $lines('#9478c4'),
                'files' => ['bgd_admin3.geojson'], 'shapes' => self::admin(3)],
            'admin_union' => [...self::HDX, 'folder' => 'unions', 'name' => 'Unions', 'category' => 'boundaries', 'min_zoom' => 10, 'style' => $lines('#ad97d3'),
                'source' => 'geoBoundaries, from BBS and OCHA', 'source_url' => 'https://www.geoboundaries.org/', 'data_date' => '2020', 'attribution' => 'Unions: geoBoundaries, BBS, OCHA (CC BY 3.0 IGO)',
                'limitations' => 'State of 2020 and not officially confirmed. The source has no official codes or Bangla names; the upazila was found from the position of each union.',
                'files' => ['geoBoundaries-BGD-ADM4.geojson'], 'shapes' => self::unions(...)],

            'waterways' => [...self::OSM, 'name' => 'Rivers and canals', 'category' => 'water', 'min_zoom' => 7, 'limitations' => self::OSM_LIMITS,
                'style' => $lines('#2b6cb0', [$class('river', 'River', '#2b6cb0'), $class('riverbank', 'River surface', '#7fb2e5'), $class('canal', 'Canal', '#1a8f9c'), $class('stream', 'Stream', '#5a9bd8'), $class('drain', 'Drain', '#8a9aa8')]),
                'files' => ['gis_osm_waterways_free_1', 'gis_osm_water_a_free_1'], 'shapes' => self::waterways(...)],
            'water_bodies' => [...self::OSM, 'name' => 'Lakes, ponds and wetlands', 'category' => 'water', 'min_zoom' => 7, 'limitations' => self::OSM_LIMITS.' Lakes and ponds have one class in the source.',
                'style' => $lines('#4a90d9', [$class('water', 'Lake or pond', '#4a90d9'), $class('reservoir', 'Reservoir', '#2c5f9e'), $class('wetland', 'Wetland', '#5fae9b')]),
                'files' => ['gis_osm_water_a_free_1'], 'shapes' => self::waterBodies(...)],
            'roads' => [...self::OSM, 'name' => 'Roads', 'category' => 'transport', 'min_zoom' => 6, 'limitations' => self::OSM_LIMITS,
                'style' => $lines('#b45f06', [$class('highway', 'National highway', '#a83232'), $class('primary', 'Regional highway', '#c96a1b'), $class('secondary', 'Secondary road', '#b8912a'), $class('tertiary', 'Tertiary road', '#8c8c4a'), $class('local', 'Local road', '#8a8a8a'), $class('path', 'Track or path', '#a89f91')]),
                'files' => ['gis_osm_roads_free_1'], 'shapes' => self::roads(...)],
            'railways' => [...self::OSM, 'name' => 'Railways', 'category' => 'transport', 'min_zoom' => 7, 'limitations' => self::OSM_LIMITS, 'style' => $lines('#444444'),
                'files' => ['gis_osm_railways_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_railways_free_1", fn (string $kind) => ['class' => null, 'max_from' => 9])],
            'industrial' => [...self::OSM, 'name' => 'Industrial areas', 'category' => 'industry', 'min_zoom' => 8, 'style' => $lines('#8d6bb0'),
                'limitations' => self::OSM_LIMITS.' The source does not say which industry it is. An industrial area is context, not proof of pollution.',
                'files' => ['gis_osm_landuse_a_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_landuse_a_free_1", fn (string $kind) => $kind === 'industrial' ? ['class' => null] : null)],
            'farmland' => [...self::OSM, 'name' => 'Farmland', 'category' => 'agriculture', 'min_zoom' => 8,
                'style' => $lines('#e3c565', [$class('farmland', 'Farmland', '#e3c565'), $class('farmyard', 'Farmyard', '#b98b4a'), $class('orchard', 'Orchard', '#a9b84a')]),
                'limitations' => self::OSM_LIMITS.' Only a small part of the farmland is mapped, and crops are not given. The land cover layer shows cropland everywhere.',
                'files' => ['gis_osm_landuse_a_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_landuse_a_free_1", fn (string $kind) => match ($kind) {
                    'farmland', 'farmyard' => ['class' => $kind], 'allotments' => ['class' => 'farmland'], 'orchard', 'vineyard' => ['class' => 'orchard'], default => null
                })],
            'land_use' => [...self::OSM, 'name' => 'Land use', 'category' => 'land_use', 'min_zoom' => 8, 'limitations' => self::OSM_LIMITS.' Large parts of the country have no land use yet.',
                'style' => ['color' => '#a08a78', 'classes' => array_map(fn (string $key) => $class($key, ...LandClasses::ALL[$key]), array_keys(LandClasses::ALL))],
                'files' => ['gis_osm_landuse_a_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_landuse_a_free_1", fn (string $kind) => isset(LandClasses::OSM[$kind]) ? ['class' => LandClasses::OSM[$kind]] : null)],
            'land_cover' => ['folder' => 'landcover', 'kind' => 'raster', 'name' => 'Land cover 2021', 'category' => 'land_use', 'min_zoom' => 5,
                'source' => 'ESA WorldCover 2021, version 200', 'source_url' => 'https://esa-worldcover.org/', 'license' => 'CC BY 4.0', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/', 'data_date' => '2021',
                'attribution' => '© ESA WorldCover project 2021 / Contains modified Copernicus Sentinel data (2021) processed by ESA WorldCover consortium',
                'resolution' => '10 m', 'limitations' => 'Land cover seen by satellite, not land use: built-up can be a home, a shop or a factory. About three of four places are right (76.7 % in the check of the source).',
                'style' => ['color' => '#4f8f4a', 'classes' => array_map(fn (int $value) => $class((string) $value, ...LandClasses::COVER[$value]), array_keys(LandClasses::COVER))],
                'files' => ['*_Map.tif'], 'shapes' => null],
            'protected_areas' => [...self::OSM, 'name' => 'Protected areas', 'category' => 'nature', 'min_zoom' => 6, 'style' => $lines('#3f7d4e'), 'limitations' => self::OSM_LIMITS.' Not an official list.',
                'files' => ['gis_osm_protected_areas_a_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_protected_areas_a_free_1", fn () => ['class' => null])],
            'places' => [...self::OSM, 'name' => 'Towns and villages', 'category' => 'places', 'min_zoom' => 6, 'limitations' => self::OSM_LIMITS,
                'style' => $lines('#333333', [$class('city', 'City', '#1f1f1f'), $class('town', 'Town', '#4d4d4d'), $class('village', 'Village or suburb', '#808080')]),
                'files' => ['gis_osm_places_free_1'], 'shapes' => fn (string $folder) => self::osm("{$folder}/gis_osm_places_free_1", fn (string $kind) => match ($kind) {
                    'national_capital', 'city' => ['class' => 'city', 'min_zoom' => 6], 'town' => ['class' => 'town', 'min_zoom' => 9],
                    'village', 'suburb', 'hamlet', 'locality' => ['class' => 'village', 'min_zoom' => 12], default => null
                })],

            'hydro_rivers' => [...self::HYDRO, 'folder' => 'hydrorivers', 'name' => 'River network with flow (HydroRIVERS)', 'category' => 'water', 'min_zoom' => 6, 'data_date' => '2019',
                'source' => 'HydroRIVERS 1.0, HydroSHEDS', 'source_url' => 'https://www.hydrosheds.org/products/hydrorivers',
                'limitations' => self::HYDRO_LIMITS.' The flow is an estimate of a model for the mean of 1971 to 2000, not a measurement.',
                'style' => $lines('#2a5f9e', [$class('large', 'Mean flow from 1,000 m³/s', '#17427a'), $class('medium', 'Mean flow from 10 m³/s', '#3f7fc0'), $class('small', 'Smaller', '#86b3dc')]),
                'files' => ['HydroRIVERS_v10_as'], 'shapes' => self::hydroRivers(...)],
            'catchments_large' => [...self::HYDRO, 'folder' => 'hydrobasins', 'name' => 'Large catchments (HydroBASINS level 6)', 'category' => 'boundaries', 'min_zoom' => 5, 'data_date' => '2014',
                'source' => 'HydroBASINS 1.c, HydroSHEDS', 'source_url' => 'https://www.hydrosheds.org/products/hydrobasins', 'limitations' => self::HYDRO_LIMITS, 'style' => $lines('#0f6b63'),
                'files' => ['hybas_as_lev06_v1c'], 'shapes' => self::catchments(6)],
            'catchments' => [...self::HYDRO, 'folder' => 'hydrobasins', 'name' => 'Catchments (HydroBASINS level 8)', 'category' => 'boundaries', 'min_zoom' => 7, 'data_date' => '2014',
                'source' => 'HydroBASINS 1.c, HydroSHEDS', 'source_url' => 'https://www.hydrosheds.org/products/hydrobasins', 'limitations' => self::HYDRO_LIMITS, 'style' => $lines('#3a9d92'),
                'files' => ['hybas_as_lev08_v1c'], 'shapes' => self::catchments(8)],
        ];
    }

    /** @return list<string> Full paths; an error when one is missing */
    public static function files(array $layer): array
    {
        $folder = config('map.data_path').DIRECTORY_SEPARATOR.$layer['folder'];
        $files = [];
        foreach ($layer['files'] as $name) {
            $found = str_contains($name, '*') ? (glob("{$folder}/{$name}") ?: []) : array_filter(
                str_contains($name, '.') ? ["{$folder}/{$name}"] : ["{$folder}/{$name}.shp", "{$folder}/{$name}.dbf"], is_file(...));
            $found !== [] || throw new RuntimeException("The files of this layer are missing. Run: php artisan metalindex:map-download {$layer['folder']}");
            array_push($files, ...$found);
        }

        return $files;
    }

    /** Changes when the files or the way they are read change. */
    public static function fingerprint(array $layer): string
    {
        return hash('sha256', self::REVISION.implode('', array_map(fn (string $file) => hash_file('sha256', $file), self::files($layer))));
    }

    /** The day of the data, when the source file says it. */
    public static function dataDate(array $layer): ?string
    {
        if (isset($layer['data_date'])) {
            return $layer['data_date'];
        }
        $source = json_decode((string) @file_get_contents(config('map.data_path')."/{$layer['folder']}/source.json"), true);

        // bangladesh-261227-free.shp.zip
        return preg_match('/-(\d\d)(\d\d)(\d\d)-free/', (string) ($source['address'] ?? ''), $m) === 1 ? "20{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /** Official BBS codes: BD10040009 is upazila 09 of district 1004. */
    private static function admin(int $level): Closure
    {
        return function (string $folder) use ($level) {
            $code = fn (array $p, int $of) => $of === 0 ? 'BD' : preg_replace('/^BD/', '', (string) $p["adm{$of}_srcid"]);
            foreach (GeoJsonFile::features("{$folder}/bgd_admin{$level}.geojson") as $feature) {
                $p = $feature['properties'];
                yield [
                    'geometry' => $feature['geometry'], 'source_id' => $p["adm{$level}_pcode"], 'name' => $p["adm{$level}_name"], 'name_bn' => null,
                    'code' => $code($p, $level), 'parent_code' => $level === 0 ? null : $code($p, $level - 1), 'max_from' => 0,
                ];
            }
        };
    }

    private static function unions(string $folder): iterable
    {
        $upazilas = MapLayer::query()->where('code', 'admin_upazila')->value('current_version_id')
            ?? throw new RuntimeException('Import the upazilas first: unions are placed in them.');
        foreach (GeoJsonFile::features("{$folder}/geoBoundaries-BGD-ADM4.geojson") as $feature) {
            try {
                $geometry = Geometry::clean($feature['geometry']);
            } catch (BadShape $e) {
                yield $e;

                continue;
            }
            [$x, $y] = Geometry::inside($geometry);
            $parent = DB::selectOne("SELECT code FROM map_features WHERE map_layer_version_id = ? AND ST_Contains(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) LIMIT 1", [$upazilas, "POINT({$x} {$y})"]);
            yield [
                'geometry' => $geometry, 'source_id' => $feature['properties']['shapeID'] ?? null, 'name' => $feature['properties']['shapeName'] ?? null,
                'parent_code' => $parent?->code, 'max_from' => 10,
            ];
        }
    }

    private static function waterways(string $folder): iterable
    {
        yield from self::osm("{$folder}/gis_osm_waterways_free_1", fn (string $kind) => match ($kind) {
            'river' => ['class' => 'river', 'min_zoom' => 7, 'max_from' => 9], 'canal' => ['class' => 'canal', 'min_zoom' => 11, 'max_from' => 13],
            'stream', 'drain' => ['class' => $kind, 'min_zoom' => 13, 'max_from' => 14], default => null
        });
        // Wide rivers are drawn as areas as well.
        yield from self::osm("{$folder}/gis_osm_water_a_free_1", fn (string $kind) => $kind === 'riverbank' ? ['class' => 'riverbank'] : null);
    }

    private static function waterBodies(string $folder): iterable
    {
        return self::osm("{$folder}/gis_osm_water_a_free_1", fn (string $kind) => match (true) {
            $kind === 'riverbank' => null, $kind === 'reservoir' => ['class' => 'reservoir'],
            in_array($kind, ['water', 'dock'], true) => ['class' => 'water'], default => ['class' => 'wetland']
        });
    }

    private static function roads(string $folder): iterable
    {
        return self::osm("{$folder}/gis_osm_roads_free_1", function (string $kind) {
            [$class, $zoom] = match ($kind) {
                'motorway', 'trunk' => ['highway', 6], 'primary' => ['primary', 9], 'secondary' => ['secondary', 11], 'tertiary' => ['tertiary', 12],
                'motorway_link', 'trunk_link' => ['highway', 12], 'primary_link' => ['primary', 12], 'secondary_link' => ['secondary', 13], 'tertiary_link' => ['tertiary', 13],
                'residential', 'unclassified', 'living_street', 'busway' => ['local', 14], 'service' => ['local', 15],
                default => ['path', 15],
            };

            return ['class' => $class, 'min_zoom' => $zoom, 'max_from' => $zoom];
        });
    }

    private static function hydroRivers(string $folder): iterable
    {
        foreach (ShapeFile::features("{$folder}/HydroRIVERS_v10_as", self::REGION) as ['properties' => $p, 'geometry' => $geometry]) {
            // ORD_FLOW: 3 starts at 1,000 m³/s, 5 at 10 m³/s.
            [$class, $zoom] = match (true) {
                (int) $p['ORD_FLOW'] <= 3 => ['large', 6], (int) $p['ORD_FLOW'] <= 5 => ['medium', 8], default => ['small', 11]
            };
            $flow = (float) $p['DIS_AV_CMS'];
            yield [
                'geometry' => $geometry, 'source_id' => $p['HYRIV_ID'], 'class' => $class, 'min_zoom' => $zoom, 'max_from' => $zoom,
                'properties' => ['Mean flow, estimate' => number_format($flow, $flow < 10 ? 1 : 0).' m³/s', 'Land drained upstream' => number_format((float) $p['UPLAND_SKM']).' km²', 'Strahler order' => (int) $p['ORD_STRA']],
            ];
        }
    }

    private static function catchments(int $level): Closure
    {
        $area = fn (string $km2) => number_format((float) $km2, (float) $km2 < 10 ? 1 : 0).' km²';

        return function (string $folder) use ($level, $area) {
            foreach (ShapeFile::features("{$folder}/hybas_as_lev0{$level}_v1c", self::REGION) as ['properties' => $p, 'geometry' => $geometry]) {
                yield [
                    'geometry' => $geometry, 'source_id' => $p['HYBAS_ID'], 'code' => $p['PFAF_ID'], 'max_from' => 0,
                    'properties' => ['Area' => $area($p['SUB_AREA']), 'Area with everything upstream' => $area($p['UP_AREA'])],
                ];
            }
        };
    }

    /** @param  Closure(string): ?array<string, mixed>  $pick  Class and zoom for a kind of the source; NULL leaves it out */
    private static function osm(string $path, Closure $pick): iterable
    {
        foreach (ShapeFile::features($path) as ['properties' => $p, 'geometry' => $geometry]) {
            $picked = $pick($p['fclass']);
            if ($picked === null) {
                continue;
            }
            $name = ($p['name'] ?? '') === '' ? null : $p['name'];
            yield [
                ...$picked, 'geometry' => $geometry, 'source_id' => $p['osm_id'], 'source_class' => $p['fclass'], 'name' => $name,
                'name_bn' => $name !== null && preg_match('/\p{Bengali}/u', $name) === 1 ? $name : null,
                'properties' => ($p['ref'] ?? '') === '' ? [] : ['ref' => $p['ref']],
            ];
        }
    }
}
