<?php

/* The WebSocket server: php artisan reverb:start (SPATIAL.md). */
return [
    'default' => 'reverb',

    'servers' => [
        'reverb' => [
            // Only this computer. In production the web server passes connections on.
            'host' => env('REVERB_SERVER_HOST', '127.0.0.1'),
            'port' => env('REVERB_SERVER_PORT', 8090),
            'path' => env('REVERB_SERVER_PATH', ''),
            'hostname' => env('REVERB_HOST'),
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],
    ],

    'apps' => [
        'provider' => 'config',
        'apps' => [[
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            // Reverb compares host names only. Pages of other addresses are refused.
            'allowed_origins' => array_values(array_filter(array_map(fn (string $url) => parse_url(trim($url), PHP_URL_HOST), explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173'))))),
            'ping_interval' => 60,
            'activity_timeout' => 30,
            'max_connections' => env('REVERB_MAX_CONNECTIONS'),
            'max_message_size' => 10_000,
            // Browsers only listen.
            'accept_client_events_from' => 'none',
            'rate_limiting' => ['enabled' => true, 'max_attempts' => 60, 'decay_seconds' => 60, 'terminate_on_limit' => false],
        ]],
    ],
];
