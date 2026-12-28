<?php

/*
 | Spatial analysis (SPATIAL.md). The calculations run in Python, started by the queue worker;
 | the live updates go through Laravel Reverb.
 */
return [
    'python' => env('SPATIAL_PYTHON') ?: base_path(PHP_OS_FAMILY === 'Windows' ? 'spatial/.venv/Scripts/python.exe' : 'spatial/.venv/bin/python'),

    'limits' => [
        // Less than the $timeout of the job (85), which is less than retry_after of the queue (90).
        'seconds' => (int) env('SPATIAL_MAX_SECONDS', 75),
        'memory_mb' => (int) env('SPATIAL_MAX_MEMORY_MB', 2048),
        'points' => (int) env('SPATIAL_MAX_POINTS', 10000),
        'cells' => (int) env('SPATIAL_MAX_CELLS', 40000),
        // Shapes of a map layer read for one analysis.
        'shapes' => (int) env('SPATIAL_MAX_SHAPES', 20000),
        // While so many analyses of one organization wait or run, nobody starts another one by hand.
        'open_jobs' => (int) env('SPATIAL_OPEN_JOBS', 20),
    ],

    // Hotspots and interpolation need at least so many sites; below "few" there is a warning.
    'least_sites' => (int) env('SPATIAL_LEAST_SITES', 10),
    'few_sites' => 30,
    // From this share of results below the detection limit on there is a warning.
    'many_below_limit' => 0.5,

    // The newest versions of a live analysis that are kept. Exported ones are never deleted.
    'versions_kept' => (int) env('SPATIAL_VERSIONS_KEPT', 20),

    // Changes within this time become one calculation.
    'debounce_seconds' => (int) env('SPATIAL_DEBOUNCE_SECONDS', 1),

    // Seasons of the Bangladesh Meteorological Department: name => months.
    'seasons' => ['Winter' => [12, 1, 2], 'Pre-monsoon' => [3, 4, 5], 'Monsoon' => [6, 7, 8, 9], 'Post-monsoon' => [10, 11]],

    // What the browser connects to. Empty: the pages ask every 30 seconds instead.
    'live' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],
];
