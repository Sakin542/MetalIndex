<?php

use App\Http\Controllers\Api\V1\Access\AccessLogController;
use App\Http\Controllers\Api\V1\Access\InvitationController;
use App\Http\Controllers\Api\V1\Access\RoleController;
use App\Http\Controllers\Api\V1\Access\RoleRequestController;
use App\Http\Controllers\Api\V1\Access\UserController;
use App\Http\Controllers\Api\V1\Auth\AccountController;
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
|   active         account not blocked  (otherwise 401); always right after auth:sanctum
|   verified       email verified       (otherwise 403)
|   can:x.y        permission           (otherwise 403), see App\Support\Access\PermissionCatalogue
|   can:x,user     policy on that user  (otherwise 403), see App\Policies\UserPolicy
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

    Route::get('email/change/{id}/{hash}', [AccountController::class, 'confirmEmailChange'])
        ->middleware('throttle:verification')
        ->whereNumber('id')
        ->where('hash', '[A-Fa-f0-9]{40}')
        ->name('email.change.confirm');

    Route::middleware('throttle:invitations')->prefix('invitations')->name('invitations.')->group(function () {
        Route::post('lookup', [InvitationController::class, 'lookup'])->name('lookup');
        Route::post('accept', [InvitationController::class, 'accept'])->name('accept');
    });

    // Authenticated: the user's own account
    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::put('profile', [AuthController::class, 'updateProfile'])->name('profile.update');
        Route::put('change-password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:password-reset')
            ->name('password.change');
        Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:verification')
            ->name('verification.send');

        Route::post('profile/photo', [AccountController::class, 'uploadPhoto'])->name('photo.update');
        Route::delete('profile/photo', [AccountController::class, 'deletePhoto'])->name('photo.destroy');
        Route::post('email', [AccountController::class, 'changeEmail'])
            ->middleware(['throttle:sensitive', 'throttle:verification'])->name('email.change');
        Route::delete('email', [AccountController::class, 'cancelEmailChange'])->name('email.cancel');

        Route::get('access', [AccountController::class, 'access'])->name('access');
        Route::get('login-history', [AccountController::class, 'loginHistory'])->name('login-history');
        Route::get('devices', [AccountController::class, 'devices'])->name('devices.index');
        Route::delete('devices', [AccountController::class, 'endOtherDevices'])->name('devices.destroy-others');
        Route::delete('devices/{device}', [AccountController::class, 'endDevice'])
            ->where('device', '[a-f0-9]{64}')->name('devices.destroy');

        Route::get('role-requests', [RoleRequestController::class, 'mine'])->name('role-requests.index');
        Route::post('role-requests', [RoleRequestController::class, 'store'])
            ->middleware(['verified', 'can:role_requests.create', 'throttle:role-requests'])->name('role-requests.store');
    });
});

// Reference data: heavy-metal catalogue and published standards -----------
// Reading is public; changing the metal catalogue needs metals.manage.
// Standards are read-only until the Standards Database phase.
Route::apiResource('metals', MetalController::class)->only(['index', 'show']);
Route::apiResource('standards', StandardController::class)->only(['index', 'show']);

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:metals.manage'])->group(function () {
    Route::apiResource('metals', MetalController::class)->only(['store', 'update', 'destroy']);
});

// User and role management ---------------------------------------------------
Route::get('users/{user}/photo', [UserController::class, 'photo'])
    ->withoutMiddleware('throttle:api')
    ->middleware(['auth:sanctum', 'throttle:photos', 'active', 'can:viewPhoto,user'])->whereNumber('user')->name('users.photo');

Route::middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:users.view')->name('index');
        Route::get('summary', 'summary')->middleware('can:users.view')->name('summary');
        Route::get('export', 'export')->middleware('can:users.export')->name('export');

        Route::prefix('{user}')->whereNumber('user')->group(function () {
            Route::get('/', 'show')->middleware('can:users.view')->name('show');
            Route::put('/', 'update')->middleware('can:update,user')->name('update');
            Route::put('role', 'changeRole')->middleware(['can:assignRole,user', 'throttle:sensitive'])->name('role');
            Route::post('activate', 'activate')->middleware('can:activate,user')->name('activate');
            Route::post('suspend', 'suspend')->middleware('can:suspend,user')->name('suspend');
            Route::post('deactivate', 'deactivate')->middleware('can:deactivate,user')->name('deactivate');
            Route::post('force-logout', 'forceLogout')->middleware('can:forceLogout,user')->name('force-logout');
            Route::post('password-reset', 'sendPasswordReset')
                ->middleware(['can:sendPasswordReset,user', 'throttle:invitations'])->name('password-reset');
        });
    });

    Route::prefix('invitations')->name('invitations.')->middleware('can:users.invite')
        ->controller(InvitationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware(['throttle:sensitive', 'throttle:invitations'])->name('store');
            Route::post('{invitation}/resend', 'resend')->middleware('throttle:invitations')->whereNumber('invitation')->name('resend');
            Route::post('{invitation}/cancel', 'cancel')->whereNumber('invitation')->name('cancel');
        });

    Route::prefix('role-requests')->name('role-requests.')->middleware('can:role_requests.review')
        ->controller(RoleRequestController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('{roleRequest}/approve', 'approve')->whereNumber('roleRequest')->name('approve');
            Route::post('{roleRequest}/reject', 'reject')->whereNumber('roleRequest')->name('reject');
        });

    Route::get('roles', [RoleController::class, 'index'])->middleware('can:roles.view')->name('roles.index');
    Route::middleware(['can:roles.update', 'throttle:sensitive'])->group(function () {
        Route::put('roles/{role:slug}/permissions', [RoleController::class, 'update'])->name('roles.permissions.update');
        Route::post('roles/{role:slug}/reset', [RoleController::class, 'reset'])->name('roles.reset');
    });

    Route::controller(AccessLogController::class)->group(function () {
        Route::get('activity-logs', 'activity')->middleware('can:activity_logs.view')->name('activity-logs.index');
        Route::get('activity-logs/actions', 'actions')->middleware('can:activity_logs.view')->name('activity-logs.actions');
        Route::get('activity-logs/export', 'export')->middleware('can:activity_logs.export')->name('activity-logs.export');
        Route::get('login-history', 'logins')->middleware('can:login_history.view')->name('login-history.index');
    });
});

// Research modules -----------------------------------------------------------
// Already protected (guests 401, unverified 403); implemented in later steps.
Route::middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
    Route::any('{module}/{path?}', ModuleNotAvailableController::class)
        ->where('module', 'projects|sampling-sites|samples|laboratories|measurements|analysis|reports')
        ->where('path', '.*')
        ->name('modules.pending');
});

/*
| Reserved for later steps:
|
|   organizations/      Organization management
|   pollution-indices/  Pollution index engine
|
| Unknown paths under /api/v1 return a JSON 404 from the exception renderer.
*/
