<?php

/*
| Map data, place search and limits. Base map addresses belong to the browser:
| see VITE_MAP_* in frontend/.env.example.
*/
return [
    // Downloaded source files. Git-ignored; see MAPS.md.
    'data_path' => env('MAP_DATA_PATH', storage_path('app/private/map-data')),

    // Places of an outside service, asked only when somebody presses Search. Empty provider: switched off.
    'search' => [
        'provider' => env('MAP_SEARCH_PROVIDER', 'nominatim'),
        'url' => env('MAP_SEARCH_URL', 'https://nominatim.openstreetmap.org/search'),
        // The service wants to know which application asks and how to reach its operator.
        'user_agent' => env('MAP_SEARCH_USER_AGENT', 'MetalIndex/1.0'),
        'countries' => env('MAP_SEARCH_COUNTRIES', 'bd'),
        'timeout' => (int) env('MAP_SEARCH_TIMEOUT', 6),
        'cache_days' => (int) env('MAP_SEARCH_CACHE_DAYS', 30),
        // Between two requests of the whole application. The public Nominatim allows one per second.
        'pause_ms' => (int) env('MAP_SEARCH_PAUSE_MS', 1100),
    ],

    'limits' => [
        'requests_per_minute' => (int) env('MAP_RATE_LIMIT', 600),
        'features' => 4000,   // shapes in one answer
        'markers' => 2000,    // single sites in one answer, with grouping switched off
        'upload_mb' => (int) env('MAP_UPLOAD_MAX_MB', 20),
        'upload_shapes' => 50_000,
        'upload_points' => 2_000_000,
        'upload_direct_mb' => 2, // larger files are read by the queue
    ],

    // What php artisan metalindex:map-download fetches. "members" are parts of a ZIP: only they are downloaded.
    'downloads' => [
        'admin' => [
            'url' => 'https://data.humdata.org/dataset/401d3fae-4262-48c9-891f-461fd776d49b/resource/c7c505f3-2090-4bb8-9820-ba512bf63981/download/bgd_admin_boundaries.geojson.zip',
            'members' => '/\.geojson$/i',
        ],
        'unions' => [
            'url' => 'https://www.geoboundaries.org/data/snapshots/1c423398df24ddf6e730b116567d2181c9782778d0459c3f3b76ca2f9f12b6bc/gbOpen/BGD/ADM4/geoBoundaries-BGD-ADM4.geojson',
        ],
        'osm' => [
            'url' => 'https://download.geofabrik.de/asia/bangladesh/bangladesh-latest-free.shp.zip',
            'members' => '/^gis_osm_(waterways|water_a|roads|landuse_a|railways|places|protected_areas_a)_free_1\.(shp|dbf|cpg|prj)$/',
        ],
        // Downloading means accepting the HydroSHEDS license agreement: see MAPS.md. Only two of the twelve catchment levels.
        'hydrorivers' => [
            'url' => 'https://data.hydrosheds.org/file/HydroRIVERS/HydroRIVERS_v10_as_shp.zip',
            'members' => '/HydroRIVERS_v10_as\.(shp|dbf|prj)$/',
        ],
        'hydrobasins' => [
            'url' => 'https://data.hydrosheds.org/file/hydrobasins/standard/hybas_as_lev01-12_v1c.zip',
            'members' => '/^hybas_as_lev0[68]_v1c\.(shp|dbf|prj)$/',
        ],
        'landcover' => [
            'url' => 'https://esa-worldcover.s3.eu-central-1.amazonaws.com/v200/2021/map/',
            'files' => array_map(fn (string $tile) => "ESA_WorldCover_10m_2021_v200_{$tile}_Map.tif", ['N18E087', 'N18E090', 'N21E087', 'N21E090', 'N24E087', 'N24E090']),
        ],
    ],
];
