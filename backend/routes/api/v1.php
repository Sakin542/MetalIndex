<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MetalController;
use App\Http\Controllers\Api\V1\ModuleNotAvailableController;
use App\Http\Controllers\Api\V1\StandardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MetalIndex API v1  (/api/v1/...)
|--------------------------------------------------------------------------
|
| Authentication is Laravel Sanctum's cookie-based SPA mode. Middleware used:
|   auth:sanctum   signed in            (otherwise 401)
|   verified       email verified       (otherwise 403)
|   can:...        authorization gate   (otherwise 403); full RBAC arrives in STEP 05
|   throttle:...   rate limiters defined in AppServiceProvider (429)
|
*/

// System -------------------------------------------------------------------
Route::get('health', HealthController::class)->name('health');

// Authentication -----------------------------------------------------------
Route::prefix('auth')->name('auth.')->group(function () {
    // Public
    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->name('register');
        Route::post('login', [AuthController::class, 'login'])->name('login');
    });

    Route::middleware('throttle:password-reset')->group(function () {
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->name('password.email');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->name('password.reset');
    });

    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:verification')
        ->whereNumber('id')
        ->where('hash', '[A-Fa-f0-9]{40}')
        ->name('verification.verify');

    // Authenticated
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::put('profile', [AuthController::class, 'updateProfile'])->name('profile.update');
        Route::put('change-password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:password-reset')
            ->name('password.change');
        Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:verification')
            ->name('verification.send');
    });
});

// Reference data: metals and their guideline / background standards --------
// Reading is public; changing reference data needs a verified administrator.
Route::apiResource('metals', MetalController::class)->only(['index', 'show']);
Route::apiResource('standards', StandardController::class)->only(['index', 'show']);

Route::middleware(['auth:sanctum', 'verified', 'can:manage-reference-data'])->group(function () {
    Route::apiResource('metals', MetalController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('standards', StandardController::class)->only(['store', 'update', 'destroy']);
});

// Research modules -----------------------------------------------------------
// Already protected (guests 401, unverified 403); implemented in later steps.
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::any('{module}/{path?}', ModuleNotAvailableController::class)
        ->where('module', 'projects|sampling-sites|samples|laboratories|measurements|analysis|reports')
        ->where('path', '.*')
        ->name('modules.pending');
});

/*
| Reserved for later steps:
|
|   users/              STEP 05  Users, roles and permissions (RBAC)
|   organizations/      Organization management
|   pollution-indices/  Pollution index engine
|
| Unknown paths under /api/v1 return a JSON 404 from the exception renderer.
*/
