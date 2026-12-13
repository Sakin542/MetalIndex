<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MetalController;
use App\Http\Controllers\Api\V1\StandardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MetalIndex API v1  (/api/v1/...)
|--------------------------------------------------------------------------
*/

// System -------------------------------------------------------------------
Route::get('health', HealthController::class)->name('health');

// Reference data: metals and their guideline / background standards --------
Route::apiResource('metals', MetalController::class)->only(['index', 'show']);
Route::apiResource('standards', StandardController::class)->only(['index', 'show']);

// Writes are guarded until STEP 04 swaps 'api.writes' for
// ['auth:sanctum', role/permission middleware].
Route::middleware('api.writes')->group(function () {
    Route::apiResource('metals', MetalController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('standards', StandardController::class)->only(['store', 'update', 'destroy']);
});

/*
| Reserved route groups, added by later steps:
|
|   auth/               STEP 04  Authentication (Sanctum)
|   users/              STEP 04  Users, roles and permissions
|   organizations/      Organization management
|   projects/           Project management
|   sampling-sites/     Sampling management
|   samples/            Sampling management
|   laboratories/       Laboratory management
|   measurements/       Measurement management
|   pollution-indices/  Pollution index engine
|   analysis/           Statistical engine
|   reports/            Reports
|
| Unknown paths under /api/v1 return a JSON 404 from the exception renderer.
*/
