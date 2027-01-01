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

    // Application release version (semantic versioning), shown by /api/v1/health.
    'version' => env('APP_VERSION', '1.0.0'),

    'api' => [
        // Current public API version; routes live under /api/{version}.
        'version' => 'v1',

        // Requests per minute per client (user id once authenticated, IP before that).
        'rate_limit' => (int) env('API_RATE_LIMIT', 240),

        // Pagination defaults for list endpoints.
        'per_page' => 15,
        'max_per_page' => 100,
    ],

    // The React SPA. Email links (verification, password reset) open pages here.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    'auth' => [
        // When true, accounts with an unverified email address cannot log in.
        // When false they can, but routes behind the `verified` middleware still refuse them.
        'require_verified_email_for_login' => (bool) env('AUTH_REQUIRE_VERIFIED_EMAIL_FOR_LOGIN', false),

        // Failed logins allowed per email address + IP before a temporary lockout.
        'login_max_attempts' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5),
        'login_decay_seconds' => (int) env('AUTH_LOGIN_DECAY_SECONDS', 60),

        // Minutes a signed email-verification link stays valid.
        'verification_expire' => (int) env('AUTH_VERIFICATION_EXPIRE', 60),

        // Days an invitation link stays valid.
        'invitation_expire_days' => max(1, (int) env('AUTH_INVITATION_EXPIRE_DAYS', 7)),

        // Months sign-in attempts are kept before model:prune deletes them.
        'login_history_months' => max(1, (int) env('AUTH_LOGIN_HISTORY_MONTHS', 12)),
    ],

    'organizations' => [
        // Invitations one organization may send per hour, resending included.
        'invitations_per_hour' => max(1, (int) env('ORGANIZATION_INVITATIONS_PER_HOUR', 30)),

        // Minutes until a visit of a platform administrator ends by itself.
        'support_minutes' => min(480, max(5, (int) env('ORGANIZATION_SUPPORT_MINUTES', 60))),

        // Minutes a link to a private file works. It is bound to one person.
        'file_link_minutes' => min(60, max(1, (int) env('ORGANIZATION_FILE_LINK_MINUTES', 5))),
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

        // Maximum size of a profile photo in kilobytes.
        'photo_max_kb' => 2048,

        // Reports, SOPs, certificates and training files of laboratories, in kilobytes.
        'laboratory_max_kb' => (int) env('LABORATORY_UPLOAD_MAX_KB', 20480),

        // Address of a ClamAV daemon, e.g. tcp://clamav:3310. Empty: files are not scanned, and the app says so.
        'clamav' => env('CLAMAV_ADDRESS'),

        // Extensions accepted for laboratory/field dataset imports.
        'dataset_types' => ['csv', 'txt', 'xlsx', 'xls'],
    ],

];
