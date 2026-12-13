<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Everything here is prefixed with /api and runs through the "api"
| middleware group (JSON, malformed-body check, rate limiting, security
| headers). Each API version lives in its own file under routes/api/ so a
| future v2 can be added next to v1 without touching it.
|
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api/v1.php'));
