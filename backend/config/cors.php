<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| The React + Vite frontend runs on a different origin (http://localhost:5173
| in development), so the browser needs CORS headers to call this API.
|
| Allowed origins come from CORS_ALLOWED_ORIGINS (comma separated) so staging
| and production domains are configured per environment, never hardcoded.
|
| Browsers reject "Access-Control-Allow-Origin: *" on credentialed requests,
| and allowing every origin with credentials would be unsafe anyway, so a
| wildcard is dropped whenever credentials are supported.
|
*/

$supportsCredentials = filter_var(env('CORS_SUPPORTS_CREDENTIALS', true), FILTER_VALIDATE_BOOLEAN);

$allowedOrigins = array_values(array_filter(
    array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173'))),
    fn (string $origin) => $origin !== '' && ! ($supportsCredentials && $origin === '*'),
));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Origin',
        'X-Organization-Id',
        'X-Requested-With',
        'X-XSRF-TOKEN',
    ],

    'exposed_headers' => [
        'Retry-After',
        'X-RateLimit-Limit',
        'X-RateLimit-Remaining',
    ],

    // Browsers may cache a preflight response for this many seconds.
    'max_age' => 3600,

    // Needed for Sanctum cookie-based SPA authentication (STEP 04).
    'supports_credentials' => $supportsCredentials,

];
