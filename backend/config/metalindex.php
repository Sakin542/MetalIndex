<?php

/*
|--------------------------------------------------------------------------
| MetalIndex application settings
|--------------------------------------------------------------------------
|
| Domain-specific configuration for the MetalIndex API. Everything that may
| differ between environments is read from .env so nothing is hardcoded.
|
*/

return [

    'api' => [
        // Current public API version; routes live under /api/{version}.
        'version' => 'v1',

        // Requests per minute per client (user id once authenticated, IP before that).
        'rate_limit' => (int) env('API_RATE_LIMIT', 60),

        // Pagination defaults for list endpoints.
        'per_page' => 15,
        'max_per_page' => 100,

        // Write endpoints (POST/PUT/PATCH/DELETE) are open only when this is true.
        // Keep it false outside local development: STEP 04 replaces this switch
        // with Sanctum authentication and role-based authorization.
        'open_writes' => (bool) env('API_OPEN_WRITES', false),
    ],

    'validation' => [
        // Accepted range for concentration values (in the unit supplied with them).
        'concentration' => [
            'min' => 0,
            'max' => 1_000_000,
            'decimals' => 6, // matches DECIMAL(16,6) columns
        ],
    ],

    'uploads' => [
        // Maximum size of a dataset upload in kilobytes.
        'max_kb' => (int) env('UPLOAD_MAX_KB', 10240),

        // Extensions accepted for laboratory/field dataset imports.
        'dataset_types' => ['csv', 'txt', 'xlsx', 'xls'],
    ],

];
