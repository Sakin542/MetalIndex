<?php

use App\Http\Controllers\Api\V1\Access\AccessLogController;
use App\Http\Controllers\Api\V1\Access\InvitationController;
use App\Http\Controllers\Api\V1\Access\RoleController;
use App\Http\Controllers\Api\V1\Access\RoleRequestController;
use App\Http\Controllers\Api\V1\Access\UserController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\Auth\AccountController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Field\FieldSyncController;
use App\Http\Controllers\Api\V1\Field\FieldVisitController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Map\MapController;
use App\Http\Controllers\Api\V1\Map\MapLayerController;
use App\Http\Controllers\Api\V1\Map\MapViewController;
use App\Http\Controllers\Api\V1\MetalController;
use App\Http\Controllers\Api\V1\MetalGroupController;
use App\Http\Controllers\Api\V1\Organization\DepartmentController;
use App\Http\Controllers\Api\V1\Organization\MemberController;
use App\Http\Controllers\Api\V1\Organization\MyOrganizationController;
use App\Http\Controllers\Api\V1\Organization\OrganizationController;
use App\Http\Controllers\Api\V1\Organization\OrganizationInvitationController;
use App\Http\Controllers\Api\V1\Organization\OrganizationSettingController;
use App\Http\Controllers\Api\V1\Organization\SupportAccessController;
use App\Http\Controllers\Api\V1\Organization\TeamController;
use App\Http\Controllers\Api\V1\OrganizationMetalController;
use App\Http\Controllers\Api\V1\Project\ProjectController;
use App\Http\Controllers\Api\V1\Project\ProjectMemberController;
use App\Http\Controllers\Api\V1\Project\ProjectPlanController;
use App\Http\Controllers\Api\V1\Project\TargetMetalController;
use App\Http\Controllers\Api\V1\Research\AnalysisController;
use App\Http\Controllers\Api\V1\Research\ImportController;
use App\Http\Controllers\Api\V1\Research\RecordController;
use App\Http\Controllers\Api\V1\Research\WorkflowController;
use App\Http\Controllers\Api\V1\Research\WorkspaceController;
use App\Http\Controllers\Api\V1\Samples\PreservationRuleController;
use App\Http\Controllers\Api\V1\Samples\SampleController;
use App\Http\Controllers\Api\V1\Samples\SamplePhotoController;
use App\Http\Controllers\Api\V1\Samples\SampleTransferController;
use App\Http\Controllers\Api\V1\Samples\SavedFilterController;
use App\Http\Controllers\Api\V1\Sampling\PlanController;
use App\Http\Controllers\Api\V1\Sampling\PlanExportController;
use App\Http\Controllers\Api\V1\Sampling\PlanPointController;
use App\Http\Controllers\Api\V1\Sampling\VisitController;
use App\Http\Controllers\Api\V1\Site\SiteController;
use App\Http\Controllers\Api\V1\Site\SiteNoteController;
use App\Http\Controllers\Api\V1\Site\SitePhotoController;
use App\Http\Controllers\Api\V1\Site\SiteTransferController;
use App\Http\Controllers\Api\V1\Spatial\LiveController;
use App\Http\Controllers\Api\V1\Spatial\SpatialAnalysisController;
use App\Http\Controllers\Api\V1\Spatial\SpatialExportController;
use App\Http\Controllers\Api\V1\StandardController;
use App\Http\Controllers\Api\V1\Tracking\CheckListController;
use App\Http\Controllers\Api\V1\Tracking\CustodyController;
use App\Http\Controllers\Api\V1\Tracking\LabelController;
use App\Http\Controllers\Api\V1\Tracking\TrackingController;
use App\Http\Controllers\Api\V1\Custody\TransferController;
use App\Http\Controllers\Api\V1\Custody\ReceiptController;
use App\Http\Controllers\Api\V1\Custody\StorageController;
use App\Http\Controllers\Api\V1\Custody\LaboratoryTeamController;
use App\Http\Controllers\Api\V1\Custody\ContainerWorkController;
use App\Http\Controllers\Api\V1\Custody\CustodyRecordController;
use App\Http\Controllers\Api\V1\Laboratory\AccreditationController;
use App\Http\Controllers\Api\V1\Laboratory\InstrumentController;
use App\Http\Controllers\Api\V1\Laboratory\LaboratoryController;
use App\Http\Controllers\Api\V1\Laboratory\LaboratoryFileController;
use App\Http\Controllers\Api\V1\Laboratory\LaboratoryPeopleController;
use App\Http\Controllers\Api\V1\Laboratory\LaboratoryReportController;
use App\Http\Controllers\Api\V1\Laboratory\MethodController;
use App\Support\Research\ResearchModules;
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
|   tenant         works in the organization of the header X-Organization-Id (otherwise 400, 403 or
|                  404 with a `code`), see ResolveOrganization. Every route that reads or changes
|                  data of an organization needs it; a test asks for a decision on every new route.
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
        Route::get('preferences', [AccountController::class, 'preferences'])->name('preferences.show');
        Route::put('preferences', [AccountController::class, 'updatePreferences'])->name('preferences.update');
        Route::get('notification-preferences', [WorkspaceController::class, 'notificationPreferences'])
            ->middleware('can:notifications.update_preferences')->name('notification-preferences.show');
        Route::put('notification-preferences', [WorkspaceController::class, 'updateNotificationPreferences'])
            ->middleware('can:notifications.update_preferences')->name('notification-preferences.update');
        Route::get('login-history', [AccountController::class, 'loginHistory'])->name('login-history');
        Route::get('devices', [AccountController::class, 'devices'])->name('devices.index');
        Route::delete('devices', [AccountController::class, 'endOtherDevices'])->name('devices.destroy-others');
        Route::delete('devices/{device}', [AccountController::class, 'endDevice'])
            ->where('device', '[a-f0-9]{64}')->name('devices.destroy');

        // Organizations the user belongs to; {organization} routes are further below.
        Route::middleware('verified')->group(function () {
            Route::get('organizations', [MyOrganizationController::class, 'index'])->name('organizations.index');
            Route::put('organizations/current', [MyOrganizationController::class, 'switch'])->name('organizations.switch');
            Route::post('invitations/join', [InvitationController::class, 'join'])
                ->middleware('throttle:invitations')->name('invitations.join');
        });

        Route::get('role-requests', [RoleRequestController::class, 'mine'])->name('role-requests.index');
        Route::post('role-requests', [RoleRequestController::class, 'store'])
            ->middleware(['verified', 'can:role_requests.create', 'throttle:role-requests'])->name('role-requests.store');
    });
});

// Reference data: heavy-metal catalogue and published standards -----------
// Reading is public; changing the metal catalogue needs metals.manage.
// Standards are read-only until the Standards Database phase.
Route::get('metals/form', [MetalController::class, 'form'])->middleware(['auth:sanctum', 'active', 'verified', 'can:metals.manage'])->name('metals.form');
Route::apiResource('metals', MetalController::class)->only(['index', 'show']);
Route::apiResource('standards', StandardController::class)->only(['index', 'show']);

// Places by name, from the outside service. The public map uses it too.
Route::get('map/places', [MapController::class, 'places'])->middleware('throttle:places')->name('map.places');

Route::middleware(['auth:sanctum', 'active', 'verified', 'can:metals.manage'])->group(function () {
    Route::apiResource('metals', MetalController::class)->only(['store', 'update', 'destroy']);
    Route::controller(MetalController::class)->prefix('metals/{metal}')->name('metals.')->whereNumber('metal')->group(function () {
        Route::post('archive', 'archive')->name('archive');
        Route::post('restore', 'restore')->name('restore');
        Route::get('history', 'history')->name('history');
    });
});

// Changes of the standard metals, for people who are signed in but not (yet) in an organization.
Route::middleware(['auth:sanctum', 'active', 'verified'])->controller(LiveController::class)->prefix('live')->name('live.')->group(function () {
    Route::get('config', 'config')->name('config');
    Route::post('auth', 'authorize')->name('auth');
});

// The metals of an organization: the standard ones and its own. MetalPolicy says who changes them.
Route::middleware(['auth:sanctum', 'active', 'verified', 'tenant'])->group(function () {
    Route::controller(OrganizationMetalController::class)->prefix('organization-metals')->name('organization-metals.')->whereNumber('metal')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('options', 'options')->name('options');
        Route::get('elements', 'elements')->name('elements');
        Route::get('compare', 'compare')->name('compare');
        Route::get('export', 'export')->name('export');
        Route::put('order', 'order')->name('order');
        Route::prefix('{metal}')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            foreach (['accept', 'verify', 'archive', 'restore'] as $action) {
                Route::post($action, $action)->name($action);
            }
            Route::get('history', 'history')->name('history');
            Route::get('usage', 'usage')->name('usage');
            Route::get('convert', 'convert')->name('convert');
            Route::put('settings', 'saveSettings')->name('settings');
        });
    });
    Route::controller(MetalGroupController::class)->prefix('metal-groups')->name('metal-groups.')->whereNumber('group')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{group}', 'update')->name('update');
        Route::delete('{group}', 'destroy')->name('destroy');
    });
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

// Map layers of the platform. Their data comes from php artisan metalindex:map-import.
Route::middleware(['auth:sanctum', 'active', 'verified', 'can:gis.system_layers.manage'])->controller(MapLayerController::class)->prefix('system-map-layers')->name('system-map-layers.')->group(function () {
    Route::get('/', 'system')->name('index');
    Route::put('{code}', 'updateSystem')->where('code', '[a-z_]{1,40}')->name('update');
});

// Organizations -------------------------------------------------------------
// {organization} answers 404 to everybody without access; records below it are looked
// up inside it. can:x,organization asks App\Policies\OrganizationPolicy.
// Without `tenant`: the logo (the switcher shows those of all own organizations) and what
// a platform administrator does from the list, without a look inside.
Route::get('organizations/{organization}/logo', [OrganizationController::class, 'logo'])
    ->withoutMiddleware('throttle:api')
    ->middleware(['auth:sanctum', 'throttle:photos', 'active', 'verified', 'can:viewLogo,organization'])
    ->whereNumber('organization')->name('organizations.logo');

Route::middleware(['auth:sanctum', 'active', 'verified'])->prefix('organizations')->name('organizations.')->group(function () {
    Route::controller(OrganizationController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:organizations.view')->name('index');
        Route::post('/', 'store')->middleware('can:organizations.create')->name('store');

        Route::prefix('{organization}')->whereNumber('organization')->group(function () {
            Route::post('suspend', 'suspend')->middleware('can:suspend,organization')->name('suspend');
            Route::post('archive', 'archive')->middleware(['can:archive,organization', 'throttle:sensitive'])->name('archive'); // also its Owner
            Route::post('restore', 'restore')->middleware('can:restore,organization')->name('restore');
            Route::post('owner', 'assignOwner')->middleware(['can:assignOwner,organization', 'throttle:invitations'])->name('owner');
        });
    });
    Route::post('{organization}/support-access', [SupportAccessController::class, 'store'])->whereNumber('organization')
        ->middleware(['can:visit,organization', 'throttle:sensitive'])->name('support-access.store');

    Route::prefix('{organization}')->middleware('tenant')->whereNumber(['organization', 'member', 'invitation', 'department', 'team'])->scopeBindings()->group(function () {
        Route::controller(OrganizationController::class)->group(function () {
            Route::get('/', 'show')->middleware('can:view,organization')->name('show');
            Route::put('/', 'update')->middleware('can:update,organization')->name('update');
            Route::get('overview', 'overview')->middleware('can:view,organization')->name('overview');
            Route::get('roles', 'roles')->middleware('can:view,organization')->name('roles');
            Route::get('usage', 'usage')->middleware('can:viewSettings,organization')->name('usage');
            Route::get('activity', 'activity')->middleware('can:supervise,organization')->name('activity');
            Route::post('logo', 'uploadLogo')->middleware('can:update,organization')->name('logo.update');
            Route::delete('logo', 'deleteLogo')->middleware('can:update,organization')->name('logo.destroy');
            Route::post('leave', 'leave')->middleware('can:leave,organization')->name('leave');
            Route::post('transfer-ownership', 'transferOwnership')->middleware(['can:transfer,organization', 'throttle:sensitive'])->name('transfer');
        });

        Route::controller(OrganizationSettingController::class)->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', 'show')->middleware('can:viewSettings,organization')->name('show');
            Route::put('/', 'update')->middleware('can:manageSettings,organization')->name('update');
            Route::get('field', 'showField')->middleware('can:viewFieldSettings,organization')->name('field.show');
            Route::put('field', 'updateField')->middleware('can:manageFieldSettings,organization')->name('field.update');
        });

        Route::controller(MemberController::class)->prefix('members')->name('members.')->group(function () {
            Route::get('/', 'index')->middleware('can:viewMembers,organization')->name('index');
            Route::get('{member}', 'show')->middleware('can:viewMembers,organization')->name('show');
            Route::delete('{member}', 'destroy')->middleware('can:remove,member')->name('destroy');
            Route::put('{member}/role', 'changeRole')->middleware(['can:update,member', 'throttle:sensitive'])->name('role');
            Route::put('{member}/department', 'moveDepartment')->middleware('can:update,member')->name('department');
            Route::post('{member}/suspend', 'suspend')->middleware('can:update,member')->name('suspend');
            Route::post('{member}/reactivate', 'reactivate')->middleware('can:update,member')->name('reactivate');
        });

        Route::controller(OrganizationInvitationController::class)->prefix('invitations')->name('invitations.')->group(function () {
            Route::get('/', 'index')->middleware('can:supervise,organization')->name('index');
            Route::middleware('can:inviteMembers,organization')->group(function () {
                Route::post('/', 'store')->middleware('throttle:invitations')->name('store');
                Route::post('{invitation}/resend', 'resend')->middleware('throttle:invitations')->name('resend');
                Route::post('{invitation}/cancel', 'cancel')->name('cancel');
            });
        });

        Route::controller(DepartmentController::class)->prefix('departments')->name('departments.')->group(function () {
            Route::get('/', 'index')->middleware('can:view,organization')->name('index');
            Route::get('{department}', 'show')->middleware('can:view,organization')->name('show');
            Route::middleware('can:manageDepartments,organization')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::put('{department}', 'update')->name('update');
                Route::post('{department}/archive', 'archive')->name('archive');
                Route::post('{department}/restore', 'restore')->name('restore');
            });
        });

        Route::controller(TeamController::class)->prefix('teams')->name('teams.')->group(function () {
            Route::get('/', 'index')->middleware('can:view,organization')->name('index');
            Route::post('/', 'store')->middleware('can:createTeams,organization')->name('store');
            Route::get('{team}', 'show')->middleware('can:view,organization')->name('show');
            Route::put('{team}', 'update')->middleware('can:update,team')->name('update');
            Route::post('{team}/archive', 'archive')->middleware('can:archive,team')->name('archive');
            Route::post('{team}/restore', 'restore')->middleware('can:archive,team')->name('restore');
            Route::get('{team}/members', 'members')->middleware('can:viewMembers,organization')->name('members.index');
            Route::post('{team}/members', 'addMember')->middleware('can:update,team')->name('members.store');
            Route::delete('{team}/members/{member}', 'removeMember')->middleware('can:removeMember,team,member')->name('members.destroy');
            Route::put('{team}/leader', 'changeLeader')->middleware('can:update,team')->name('leader');
        });
    });
});

Route::delete('support-access', [SupportAccessController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'active', 'verified', 'can:organizations.view'])->name('support-access.destroy');

// Files ---------------------------------------------------------------------
Route::middleware(['auth:sanctum', 'active', 'verified', 'tenant'])->controller(AttachmentController::class)->prefix('attachments')->name('attachments.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{attachment}/link', 'link')->whereNumber('attachment')->name('link');
    Route::delete('{attachment}', 'destroy')->whereNumber('attachment')->name('destroy');
});
Route::get('files/{organizationId}/{userId}/{attachmentId}', [AttachmentController::class, 'download'])
    ->middleware('signed:relative')->whereNumber(['organizationId', 'userId', 'attachmentId'])->name('attachments.download');

// Research ------------------------------------------------------------------
// Records are looked up among those the person can see, so all others answer 404.
// Permissions: RecordPolicy, LaboratoryPolicy and Workflow, not the route.
Route::middleware(['auth:sanctum', 'active', 'verified', 'tenant'])->whereNumber(['id', 'userId'])->group(function () {
    // The policy decides who and, for a completed or archived project, whether at all.
    Route::prefix('projects')->name('projects.')->whereNumber(['project', 'objective', 'milestone'])->scopeBindings()->group(function () {
        Route::controller(ProjectController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('export', 'export')->name('export');
            Route::post('import', 'import')->name('import');
            Route::get('{project}', 'show')->middleware('can:view,project')->name('show');
            Route::put('{project}', 'update')->middleware('can:update,project')->name('update');
            Route::delete('{project}', 'destroy')->middleware('can:delete,project')->name('destroy');
            Route::post('{project}/status', 'status')->middleware('can:changeStatus,project')->name('status');
            Route::post('{project}/archive', 'archive')->middleware('can:archive,project')->name('archive');
            Route::post('{project}/restore', 'restore')->middleware('can:archive,project')->name('restore');
            Route::post('{project}/duplicate', 'duplicate')->middleware('can:duplicate,project')->name('duplicate');
            Route::get('{project}/activity', 'activity')->middleware('can:view,project')->name('activity');
        });
        Route::get('{project}/target-metals', [TargetMetalController::class, 'show'])->middleware('can:view,project')->name('target-metals.show');
        Route::put('{project}/target-metals', [TargetMetalController::class, 'update'])->middleware('can:update,project')->name('target-metals.update');
        Route::controller(ProjectPlanController::class)->group(function () {
            Route::middleware('can:view,project')->group(function () {
                Route::get('{project}/objectives', 'objectives')->name('objectives.index');
                Route::get('{project}/study-area', 'studyArea')->name('study-area.show');
                Route::get('{project}/milestones', 'milestones')->name('milestones.index');
            });
            Route::middleware('can:update,project')->group(function () {
                Route::post('{project}/objectives', 'storeObjective')->name('objectives.store');
                Route::put('{project}/objectives/order', 'orderObjectives')->name('objectives.order');
                Route::put('{project}/objectives/{objective}', 'updateObjective')->name('objectives.update');
                Route::delete('{project}/objectives/{objective}', 'destroyObjective')->name('objectives.destroy');
                Route::put('{project}/study-area', 'saveStudyArea')->name('study-area.update');
                Route::post('{project}/milestones', 'storeMilestone')->name('milestones.store');
                Route::post('{project}/milestones/starter', 'starterMilestones')->name('milestones.starter');
                Route::put('{project}/milestones/{milestone}', 'updateMilestone')->name('milestones.update');
                Route::delete('{project}/milestones/{milestone}', 'destroyMilestone')->name('milestones.destroy');
            });
            // Their owner may do this too.
            Route::put('{project}/objectives/{objective}/status', 'reportObjective')->middleware('can:report,objective')->name('objectives.status');
            Route::put('{project}/milestones/{milestone}/status', 'reportMilestone')->middleware('can:report,milestone')->name('milestones.status');
        });
        Route::controller(ProjectMemberController::class)->group(function () {
            Route::get('{project}/members', 'index')->middleware('can:view,project')->name('members.index');
            Route::get('{project}/progress', 'progress')->name('progress');
            Route::middleware('can:manageMembers,project')->group(function () {
                Route::post('{project}/members', 'store')->name('members.store');
                Route::delete('{project}/members/{userId}', 'destroy')->name('members.destroy');
                Route::get('{project}/candidates', 'candidates')->name('candidates');
            });
        });
        // Who may register a site is said by SaveSiteRequest and SiteTransferController.
        Route::middleware('can:view,project')->name('sites.')->group(function () {
            Route::get('{project}/sites', [SiteController::class, 'index'])->name('index');
            Route::post('{project}/sites', [SiteController::class, 'store'])->name('store');
            Route::get('{project}/sites/check', [SiteController::class, 'check'])->name('check');
            Route::post('{project}/sites/import', [SiteTransferController::class, 'import'])->name('import');
        });
        // Who may draft a plan is said by SavePlanRequest.
        Route::middleware('can:view,project')->controller(PlanController::class)->name('sampling-plans.')->group(function () {
            Route::get('{project}/sampling-plans', 'index')->name('index');
            Route::post('{project}/sampling-plans', 'store')->name('store');
        });
    });

    // Sampling sites. {photo} and {note} are looked up among those of the {site}.
    Route::prefix('sites')->name('sites.')->whereNumber(['site', 'photo', 'note'])->scopeBindings()->group(function () {
        Route::get('/', [SiteController::class, 'index'])->name('index');
        Route::get('points', [SiteController::class, 'points'])->name('points');
        Route::get('export', [SiteTransferController::class, 'export'])->name('export');
        Route::get('import-template', [SiteTransferController::class, 'template'])->name('import-template');

        Route::prefix('{site}')->group(function () {
            Route::middleware('can:view,site')->group(function () {
                Route::get('/', [SiteController::class, 'show'])->name('show');
                Route::get('depths', [SiteController::class, 'depths'])->name('depths.index');
                Route::get('history', [SiteController::class, 'history'])->name('history');
                Route::get('photos', [SitePhotoController::class, 'index'])->name('photos.index');
                Route::get('photos/{photo}/image', [SitePhotoController::class, 'image'])
                    ->withoutMiddleware('throttle:api')->middleware('throttle:photos')->name('photos.image');
                Route::get('notes', [SiteNoteController::class, 'index'])->name('notes.index');
            });
            Route::middleware('can:update,site')->group(function () {
                Route::put('/', [SiteController::class, 'update'])->name('update');
                Route::put('depths', [SiteController::class, 'saveDepths'])->name('depths.update');
                Route::post('photos', [SitePhotoController::class, 'store'])->name('photos.store');
                Route::put('photos/{photo}', [SitePhotoController::class, 'update'])->name('photos.update');
                Route::delete('photos/{photo}', [SitePhotoController::class, 'destroy'])->name('photos.destroy');
                Route::post('notes', [SiteNoteController::class, 'store'])->name('notes.store');
                Route::put('notes/{note}', [SiteNoteController::class, 'update'])->name('notes.update');
            });
            Route::middleware('can:delete,site')->group(function () {
                Route::delete('/', [SiteController::class, 'destroy'])->name('destroy');
                Route::post('archive', [SiteController::class, 'archive'])->name('archive');
                Route::post('restore', [SiteController::class, 'restore'])->name('restore');
                Route::delete('notes/{note}', [SiteNoteController::class, 'destroy'])->name('notes.destroy');
            });
        });
    });

    // Maps. Every answer is limited to what the person sees in this organization; a link or a saved view gives no access.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['project', 'layer', 'view', 'site', 'z', 'x', 'y'])->group(function () {
        Route::controller(MapController::class)->group(function () {
            Route::get('projects/{project}/map/sites', 'sites')->middleware('can:view,project')->name('projects.map.sites');
            Route::get('projects/{project}/map/extent', 'extent')->middleware('can:view,project')->name('projects.map.extent');
            Route::get('projects/{project}/map/overlays', 'overlays')->middleware('can:view,project')->name('projects.map.overlays');
            Route::get('sites/{site}/surroundings', 'surroundings')->middleware('can:view,site')->name('sites.surroundings');
            Route::prefix('map')->name('map.')->group(function () {
                Route::get('sites', 'sites')->name('sites');
                Route::get('extent', 'extent')->name('extent');
                Route::get('overlays', 'overlays')->name('overlays');
                Route::get('search', 'search')->name('search');
                Route::get('areas', 'areas')->name('areas.index');
                Route::get('areas/{area}', 'area')->where('area', '(division|district|upazila|union):[A-Za-z0-9]{1,60}')->name('areas.show');
                Route::post('exports', 'logExport')->name('exports.store');
            });
        });
        Route::controller(MapLayerController::class)->group(function () {
            Route::get('projects/{project}/map/layers', 'index')->middleware('can:view,project')->name('projects.map.layers.index');
            // Who may upload is said by LayerUploads.
            Route::post('projects/{project}/map/layers', 'store')->middleware(['can:view,project', 'throttle:uploads'])->name('projects.map.layers.store');
            Route::prefix('map/layers')->name('map.layers.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::middleware('can:view,layer')->group(function () {
                    Route::get('{layer}', 'show')->name('show');
                    Route::get('{layer}/features', 'features')->name('features');
                    Route::get('{layer}/tiles/{z}/{x}/{y}', 'tile')->name('tile');
                });
                Route::middleware('can:update,layer')->group(function () {
                    Route::put('{layer}', 'update')->name('update');
                    Route::post('{layer}/file', 'replaceFile')->middleware('throttle:uploads')->name('file');
                    Route::post('{layer}/publish', 'publish')->name('publish');
                    Route::delete('{layer}', 'destroy')->name('destroy');
                });
                Route::post('{layer}/archive', 'archive')->middleware('can:delete,layer')->name('archive');
                Route::post('{layer}/restore', 'restore')->middleware('can:delete,layer')->name('restore');
            });
        });
        Route::controller(MapViewController::class)->prefix('map/views')->name('map.views.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{view}', 'update')->name('update');
            Route::delete('{view}', 'destroy')->name('destroy');
        });
    });

    // Spatial analyses. Open pages ask often while something is calculated, so they have the limit of the maps.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['project', 'analysis', 'number'])->group(function () {
        Route::controller(LiveController::class)->prefix('broadcasting')->name('broadcasting.')->group(function () {
            Route::get('config', 'config')->name('config');
            Route::post('auth', 'authorize')->name('auth');
        });
        Route::controller(SpatialAnalysisController::class)->group(function () {
            // Who may create one is said by the controller and the service.
            Route::middleware('can:view,project')->name('projects.spatial-analyses.')->group(function () {
                Route::get('projects/{project}/spatial-options', 'options')->name('options');
                Route::get('projects/{project}/spatial-analyses', 'index')->name('index');
                Route::post('projects/{project}/spatial-analyses', 'store')->name('store');
                Route::post('projects/{project}/spatial-analyses/check', 'check')->name('check');
            });
            Route::prefix('spatial-analyses')->name('spatial-analyses.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::prefix('{analysis}')->group(function () {
                    Route::middleware('can:view,analysis')->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::get('status', 'status')->name('status');
                        Route::get('result', 'result')->name('result');
                        Route::get('versions', 'versions')->name('versions.index');
                        Route::get('versions/{number}/compare', 'compare')->name('versions.compare');
                        Route::get('history', 'history')->name('history');
                        Route::get('export', [SpatialExportController::class, 'show'])->name('export');
                        Route::post('export', [SpatialExportController::class, 'store'])->name('export.store');
                    });
                    Route::middleware('can:update,analysis')->group(function () {
                        Route::put('/', 'update')->name('update');
                        Route::post('run', 'run')->name('run');
                        Route::post('cancel', 'cancel')->name('cancel');
                    });
                    Route::post('snapshot', 'snapshot')->middleware('can:snapshot,analysis')->name('snapshot');
                    Route::middleware('can:delete,analysis')->group(function () {
                        Route::post('share', 'share')->name('share');
                        Route::post('archive', 'archive')->name('archive');
                        Route::post('restore', 'restore')->name('restore');
                    });
                });
            });
        });
    });

    // Samples. Lists only have what the person sees; {container} and {photo} are looked up among those of the {sample}.
    Route::whereNumber(['project', 'visit', 'sample', 'container', 'photo', 'import', 'rule', 'filter'])->group(function () {
        Route::controller(SampleController::class)->group(function () {
            Route::middleware('can:view,project')->prefix('projects/{project}/samples')->name('projects.samples.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('summary', 'summary')->name('summary');
                Route::get('options', 'options')->name('options');
                // Who may create one is said by the service.
                Route::post('/', 'store')->name('store');
                Route::post('check', 'check')->name('check');
            });
            Route::get('visits/{visit}/samples', 'index')->middleware('can:view,visit')->name('visits.samples.index');
            Route::post('visits/{visit}/samples', 'prepare')->middleware('can:view,visit')->name('visits.samples.store');
        });
        Route::prefix('samples')->name('samples.')->group(function () {
            Route::get('import-template', [SampleTransferController::class, 'template'])->name('import-template');
            Route::get('export', [SampleTransferController::class, 'export'])->name('export');
            Route::post('import', [SampleTransferController::class, 'import'])->name('import');
            // Asked every two seconds while a file is imported.
            Route::get('imports/{import}', [SampleTransferController::class, 'progress'])->withoutMiddleware('throttle:api')->middleware(['throttle:map', 'can:view,import'])->name('imports.show');
            Route::delete('imports/{import}', [SampleTransferController::class, 'cancel'])->middleware('can:view,import')->name('imports.cancel');
            Route::get('filters', [SavedFilterController::class, 'index'])->name('filters.index');
            Route::post('filters', [SavedFilterController::class, 'store'])->name('filters.store');
            Route::delete('filters/{filter}', [SavedFilterController::class, 'destroy'])->name('filters.destroy');
        });
        Route::controller(PreservationRuleController::class)->prefix('preservation-rules')->name('preservation-rules.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{rule}', 'update')->name('update');
            Route::delete('{rule}', 'destroy')->name('destroy');
        });
        Route::controller(SampleController::class)->prefix('samples')->name('samples.')->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('summary', 'summary')->name('summary');
            Route::get('board', 'board')->name('board');
            Route::get('options', 'options')->name('options');
            Route::post('bulk', 'bulk')->name('bulk');
            Route::prefix('{sample}')->group(function () {
                Route::get('/', 'show')->middleware('can:view,sample')->name('show');
                Route::middleware('can:viewRecord,sample')->group(function () {
                    Route::get('history', 'history')->name('history');
                    Route::get('photos', [SamplePhotoController::class, 'index'])->name('photos.index');
                    Route::get('photos/{photo}/image', [SamplePhotoController::class, 'image'])->withoutMiddleware('throttle:api')->middleware('throttle:photos')->name('photos.image');
                });
                Route::middleware('can:update,sample')->group(function () {
                    Route::put('/', 'update')->name('update');
                    Route::put('status', 'status')->name('status');
                    Route::post('containers', 'storeContainer')->name('containers.store');
                    Route::put('containers/{container}', 'updateContainer')->name('containers.update');
                    Route::delete('containers/{container}', 'destroyContainer')->name('containers.destroy');
                    Route::put('readings', 'saveReadings')->name('readings.update');
                    Route::post('photos', [SamplePhotoController::class, 'store'])->name('photos.store');
                    Route::delete('photos/{photo}', [SamplePhotoController::class, 'destroy'])->name('photos.destroy');
                });
                Route::delete('/', 'destroy')->middleware('can:delete,sample')->name('destroy');
            });
        });
    });

    // Tracking codes, labels, custody and check lists. A code only names a container: every answer checks who asks.
    // Open pages load again after each message, so they have the limit of the maps.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['project', 'sample', 'container', 'code', 'event', 'batch', 'list'])->group(function () {
        Route::get('scan/{text}', [TrackingController::class, 'scan'])->where('text', '[^/]{1,100}')->name('scan');
        Route::controller(TrackingController::class)->group(function () {
            Route::get('samples/{sample}/timeline', 'timeline')->middleware('can:view,sample')->name('samples.timeline');
            Route::get('samples/{sample}/timeline/export', 'export')->middleware('can:exportHistory,sample')->name('samples.timeline.export');
            Route::middleware('can:view,project')->prefix('projects/{project}')->name('projects.')->group(function () {
                Route::get('containers', 'index')->name('containers.index');
                Route::get('tracking-board', 'board')->name('tracking-board');
                Route::get('tracking-options', 'options')->name('tracking-options');
            });
            Route::prefix('containers/{container}')->name('containers.')->middleware('can:view,container')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('codes', 'codes')->name('codes.index');
                // Who may link one is said by the service.
                Route::post('codes', 'link')->name('codes.store');
            });
            Route::get('codes/{code}/image', 'image')->middleware('can:view,code')->name('codes.image');
            Route::post('codes/{code}/replace', 'replace')->middleware('can:update,code')->name('codes.replace');
        });
        Route::controller(CustodyController::class)->group(function () {
            Route::get('containers/{container}/custody-events', 'index')->middleware('can:view,container')->name('containers.custody-events.index');
            // Who may write one is said by the service, for each container.
            Route::post('containers/{container}/custody-events', 'store')->middleware('can:view,container')->name('containers.custody-events.store');
            Route::post('custody-events/batch', 'batch')->name('custody-events.batch');
            Route::post('custody-events/{event}/correct', 'correct')->middleware('can:view,event')->name('custody-events.correct');
            Route::get('custody-events/{event}/photo', 'photo')->middleware('can:view,event')->name('custody-events.photo');
        });
        Route::controller(LabelController::class)->group(function () {
            Route::middleware('can:view,project')->prefix('projects/{project}')->name('projects.')->group(function () {
                Route::get('labels', 'index')->name('labels.index');
                Route::post('labels', 'store')->name('labels.store');
                Route::post('labels/check', 'check')->name('labels.check');
                Route::get('labels/test-page', 'testPage')->name('labels.test-page');
                Route::get('label-batches', 'index')->name('label-batches.index');
            });
            Route::post('projects/{project}/label-batches', 'preprint')->middleware('can:manageCodes,project')->name('projects.label-batches.store');
            Route::prefix('label-batches/{batch}')->name('label-batches.')->middleware('can:view,batch')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('file', 'file')->name('file');
                Route::post('reprint', 'reprint')->name('reprint');
            });
        });
        Route::controller(CheckListController::class)->group(function () {
            Route::middleware('can:view,project')->prefix('projects/{project}/check-lists')->name('projects.check-lists.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
            });
            Route::prefix('check-lists/{list}')->name('check-lists.')->group(function () {
                Route::get('/', 'show')->middleware('can:view,list')->name('show');
                Route::middleware('can:update,list')->group(function () {
                    Route::post('scans', 'scan')->name('scans.store');
                    Route::delete('items/{container}', 'remove')->name('items.destroy');
                    Route::post('close', 'close')->name('close');
                });
            });
        });
    });

    // Laboratories. The services ask for the role in the laboratory; one that the person cannot see is not found.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['laboratory', 'member', 'authorization', 'instrument', 'method', 'version', 'body', 'accreditation', 'line', 'report', 'file', 'container', 'laboratoryMethod'])->group(function () {
        Route::controller(LaboratoryController::class)->group(function () {
            Route::get('laboratory-options', 'options')->name('laboratories.options');
            Route::get('capabilities', 'capabilities')->name('capabilities.index');
            Route::prefix('laboratories')->name('laboratories.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::post('duplicates', 'duplicates')->name('duplicates');
                Route::get('{laboratory}', 'show')->name('show');
                Route::put('{laboratory}', 'update')->name('update');
                Route::delete('{laboratory}', 'destroy')->name('destroy');
                Route::put('{laboratory}/state', 'state')->name('state');
                Route::get('{laboratory}/history', 'history')->name('history');
                Route::get('{laboratory}/logo', 'logo')->name('logo.show');
                Route::post('{laboratory}/logo', 'saveLogo')->middleware('throttle:uploads')->name('logo.store');
                Route::delete('{laboratory}/logo', 'removeLogo')->name('logo.destroy');
                Route::get('{laboratory}/dashboard', 'dashboard')->name('dashboard');
                Route::get('{laboratory}/capabilities', 'capabilities')->name('capabilities');
            });
        });
        Route::controller(LaboratoryPeopleController::class)->group(function () {
            Route::get('laboratories/{laboratory}/people', 'index')->name('laboratories.people.index');
            Route::post('laboratories/{laboratory}/people', 'store')->name('laboratories.people.store');
            Route::put('laboratory-people/{member}', 'update')->name('laboratory-people.update');
            Route::post('laboratory-people/{member}/end', 'end')->name('laboratory-people.end');
            Route::get('laboratories/{laboratory}/authorizations', 'authorizations')->name('laboratories.authorizations.index');
            Route::post('laboratories/{laboratory}/authorizations', 'authorizeWork')->name('laboratories.authorizations.store');
            Route::post('laboratory-authorizations/{authorization}/end', 'endAuthorization')->name('laboratory-authorizations.end');
        });
        Route::controller(InstrumentController::class)->group(function () {
            Route::get('laboratories/{laboratory}/instruments', 'index')->name('laboratories.instruments.index');
            Route::post('laboratories/{laboratory}/instruments', 'store')->name('laboratories.instruments.store');
            Route::prefix('instruments/{instrument}')->name('instruments.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
                Route::put('state', 'state')->name('state');
                Route::get('logs', 'logs')->name('logs.index');
                Route::post('logs', 'write')->name('logs.store');
                Route::get('logs/export', 'exportLogs')->name('logs.export');
                Route::get('calibrations', 'calibrations')->name('calibrations.index');
                Route::post('calibrations', 'calibrate')->name('calibrations.store');
                Route::post('permits', 'permit')->name('permits.store');
                Route::get('label', 'label')->name('label');
                Route::post('code', 'relabel')->name('code.store');
            });
        });
        Route::controller(MethodController::class)->group(function () {
            Route::prefix('analytical-methods')->name('analytical-methods.')->group(function () {
                Route::get('/', 'catalogue')->name('index');
                Route::post('/', 'storePublished')->name('store');
                Route::get('{method}', 'showPublished')->name('show');
                Route::put('{method}', 'updatePublished')->name('update');
            });
            Route::get('laboratories/{laboratory}/methods', 'index')->name('laboratories.methods.index');
            Route::post('laboratories/{laboratory}/methods', 'store')->name('laboratories.methods.store');
            Route::get('laboratory-methods/{laboratoryMethod}', 'show')->name('laboratory-methods.show');
            Route::post('laboratory-methods/{laboratoryMethod}/versions', 'next')->name('laboratory-methods.versions.store');
            Route::prefix('method-versions/{version}')->name('method-versions.')->group(function () {
                Route::put('/', 'update')->name('update');
                Route::put('performances', 'performance')->name('performances.update');
                Route::post('submit', 'submit')->name('submit');
                Route::post('approve', 'approve')->name('approve');
                Route::post('return', 'sendBack')->name('return');
            });
            Route::get('containers/{container}/analysis-options', 'options')->middleware('can:view,container')->name('containers.analysis-options');
        });
        Route::controller(AccreditationController::class)->group(function () {
            Route::get('accreditation-bodies', 'bodies')->name('accreditation-bodies.index');
            Route::post('accreditation-bodies', 'saveBody')->name('accreditation-bodies.store');
            Route::put('accreditation-bodies/{body}', 'saveBody')->name('accreditation-bodies.update');
            Route::get('laboratories/{laboratory}/accreditations', 'index')->name('laboratories.accreditations.index');
            Route::post('laboratories/{laboratory}/accreditations', 'store')->name('laboratories.accreditations.store');
            Route::put('accreditations/{accreditation}', 'update')->name('accreditations.update');
            Route::post('accreditations/{accreditation}/scope-lines', 'addLine')->name('accreditations.scope-lines.store');
            Route::post('accreditations/{accreditation}/scope-lines/{line}/end', 'endLine')->name('accreditations.scope-lines.end');
            Route::post('accreditations/{accreditation}/checks', 'check')->name('accreditations.checks.store');
        });
        // "reports" are the research reports of a project.
        Route::controller(LaboratoryReportController::class)->group(function () {
            Route::get('laboratories/{laboratory}/reports', 'ofLaboratory')->name('laboratories.reports.index');
            Route::post('laboratories/{laboratory}/reports', 'store')->name('laboratories.reports.store');
            Route::get('laboratories/{laboratory}/report-options', 'options')->name('laboratories.reports.options');
            Route::prefix('laboratory-reports')->name('laboratory-reports.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('export', 'export')->name('export');
                Route::prefix('{report}')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::put('/', 'update')->name('update');
                    Route::get('file', 'file')->name('file.show');
                    Route::post('file', 'upload')->middleware('throttle:uploads')->name('file.store');
                    Route::post('submit', 'submit')->name('submit');
                    Route::post('review', 'review')->name('review');
                    Route::put('checks', 'mark')->name('checks.update');
                    Route::post('accept', 'accept')->name('accept');
                    Route::post('question', 'question')->name('question');
                    Route::post('answer', 'reply')->name('answer');
                    Route::post('withdraw', 'withdraw')->name('withdraw');
                    Route::post('replace', 'replace')->name('replace');
                });
            });
        });
        Route::controller(LaboratoryFileController::class)->prefix('laboratory-files')->name('laboratory-files.')->group(function () {
            Route::post('/', 'store')->middleware('throttle:uploads')->name('store');
            Route::get('{file}', 'show')->name('show');
            Route::delete('{file}', 'destroy')->name('destroy');
        });
    });

    // Chain of custody. Who may do what depends on who has the container, so the services say it. What a person cannot see is not found.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['project', 'sample', 'container', 'transfer', 'photo', 'signature', 'place', 'laboratory', 'person', 'use', 'disposal', 'problem', 'export'])->group(function () {
        Route::controller(TransferController::class)->group(function () {
            Route::middleware('can:view,project')->prefix('projects/{project}/transfers')->name('projects.transfers.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
            });
            Route::get('transfer-options', 'options')->name('transfers.options');
            Route::post('transfers', 'store')->name('transfers.store');
            Route::prefix('transfers/{transfer}')->name('transfers.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
                Route::post('check', 'check')->name('check');
                Route::post('send', 'send')->name('send');
                Route::post('pick-up', 'pickUp')->name('pick-up');
                Route::post('hand-over', 'handOver')->name('hand-over');
                Route::post('accept', 'accept')->name('accept');
                Route::post('refuse', 'refuse')->name('refuse');
                Route::post('cancel', 'cancel')->name('cancel');
                Route::post('items/{container}/resolve', 'resolve')->name('items.resolve');
                Route::post('photos', 'addPhoto')->name('photos.store');
                Route::get('photos/{photo}/image', 'photo')->name('photos.image');
                Route::get('signatures/{signature}/image', 'signatureImage')->name('signatures.image');
            });
        });
        Route::controller(ReceiptController::class)->prefix('transfers/{transfer}')->name('transfers.')->group(function () {
            Route::post('scans', 'scan')->name('scans.store');
            Route::delete('scans/{container}', 'uncount')->name('scans.destroy');
            Route::put('items', 'check')->name('items.update');
            Route::post('temperatures', 'temperature')->name('temperatures.store');
            Route::post('receive', 'finish')->name('receive');
        });
        Route::controller(StorageController::class)->group(function () {
            Route::get('storage-ending', 'ending')->name('storage-places.ending');
            Route::prefix('storage-places')->name('storage-places.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('people', 'people')->name('people');
                Route::get('{place}', 'show')->name('show');
                Route::put('{place}', 'update')->name('update');
                Route::get('{place}/label', 'label')->name('label');
                Route::post('{place}/temperatures', 'temperature')->name('temperatures.store');
                Route::post('{place}/stock-checks', 'stockCheck')->name('stock-checks.store');
            });
        });
        Route::controller(LaboratoryTeamController::class)->group(function () {
            Route::get('custody-laboratories', 'index')->name('custody-laboratories.index');
            Route::post('laboratories/{laboratory}/members', 'add')->name('laboratories.members.store');
            Route::delete('laboratories/{laboratory}/members/{person}', 'remove')->name('laboratories.members.destroy');
            Route::put('laboratories/{laboratory}/receipt-settings', 'settings')->name('laboratories.receipt-settings');
        });
        Route::controller(ContainerWorkController::class)->group(function () {
            Route::middleware('can:view,container')->prefix('containers/{container}')->name('containers.')->group(function () {
                Route::post('analysis-use', 'startAnalysis')->name('analysis-use.store');
                Route::post('sub-samples', 'divide')->name('sub-samples.store');
                Route::post('disposal', 'requestDisposal')->name('disposal.store');
                Route::post('seal', 'seal')->name('seal');
                Route::put('hold', 'hold')->name('hold');
            });
            Route::post('analysis-uses/{use}/end', 'endAnalysis')->name('analysis-uses.end');
            Route::get('disposals', 'disposals')->name('disposals.index');
            Route::post('disposals/{disposal}/decide', 'decide')->name('disposals.decide');
            Route::post('disposals/{disposal}/finish', 'finishDisposal')->name('disposals.finish');
        });
        Route::controller(CustodyRecordController::class)->group(function () {
            Route::get('me/custody', 'mine')->name('me.custody');
            Route::get('projects/{project}/custody-board', 'projectBoard')->middleware('can:view,project')->name('projects.custody-board');
            Route::get('laboratories/{laboratory}/custody-board', 'laboratoryBoard')->name('laboratories.custody-board');
            Route::post('custody-problems/{problem}/explain', 'explain')->name('custody-problems.explain');
            Route::middleware('can:view,sample')->prefix('samples/{sample}/custody')->name('samples.custody.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('verify', 'verify')->name('verify');
                Route::post('pdf', 'samplePdf')->name('pdf');
                Route::get('csv', 'sampleCsv')->name('csv');
            });
            Route::post('transfers/{transfer}/pdf', 'transferPdf')->name('transfers.pdf');
            Route::get('transfers/{transfer}/csv', 'transferCsv')->name('transfers.csv');
            Route::get('custody-exports/{export}', 'export')->name('custody-exports.show');
            Route::get('custody-exports/{export}/file', 'file')->name('custody-exports.file');
        });
    });

    // Field work. Open pages load again after each message, and a phone sends many small batches.
    Route::withoutMiddleware('throttle:api')->middleware('throttle:map')->whereNumber(['project', 'visit', 'site', 'note', 'signature', 'device'])->group(function () {
        Route::controller(FieldSyncController::class)->group(function () {
            Route::post('sync/batch', 'batch')->name('sync.batch');
            Route::post('sync/status', 'status')->name('sync.status');
            Route::get('field/devices', 'devices')->name('field.devices.index');
            Route::post('field/devices/{device}/block', 'block')->name('field.devices.block');
        });
        Route::controller(FieldVisitController::class)->group(function () {
            Route::get('projects/{project}/field-monitor', 'monitor')->middleware('can:monitorField,project')->name('projects.field-monitor');
            Route::post('projects/{project}/held-records', 'decideHeld')->middleware('can:manageField,project')->name('projects.held-records.decide');
            Route::prefix('visits/{visit}')->name('visits.')->group(function () {
                Route::get('offline-package', 'package')->middleware('can:collect,visit')->name('offline-package');
                Route::middleware('can:viewField,visit')->group(function () {
                    Route::get('field-record', 'show')->name('field-record');
                    Route::get('notes', 'notes')->name('notes.index');
                    Route::get('signatures', 'signatures')->name('signatures.index');
                    Route::get('signatures/{signature}/image', 'signatureImage')->name('signatures.image');
                    Route::get('validation', 'validation')->name('validation');
                    Route::post('field-record/pdf', 'makePdf')->name('field-record.pdf.store');
                    Route::get('field-record/pdf', 'pdf')->name('field-record.pdf');
                });
                Route::middleware('can:collect,visit')->group(function () {
                    Route::post('start', 'run')->name('start');
                    Route::post('pause', 'run')->name('pause');
                    Route::post('resume', 'run')->name('resume');
                    Route::post('finish', 'finish')->name('finish');
                    Route::put('sites/{site}/status', 'progress')->name('sites.status');
                    Route::post('notes', 'saveNote')->name('notes.store');
                    Route::put('notes/{note}/closed', 'closeNote')->name('notes.close');
                    Route::post('signatures', 'sign')->name('signatures.store');
                    Route::delete('photos/{photo}', 'removePhoto')->whereNumber('photo')->name('photos.destroy');
                });
                Route::middleware('can:manageField,visit')->group(function () {
                    Route::post('reopen', 'reopen')->name('reopen');
                    Route::post('sites/{site}/decision', 'decideSite')->name('sites.decide');
                });
            });
        });
    });
    Route::withoutMiddleware('throttle:api')->middleware('throttle:photos')->group(function () {
        Route::post('sync/photos', [FieldSyncController::class, 'startPhoto'])->name('sync.photos.store');
        Route::patch('sync/photos/{key}', [FieldSyncController::class, 'appendPhoto'])->whereUuid('key')->name('sync.photos.append');
        Route::get('visits/{visit}/photos/{photo}/image', [FieldVisitController::class, 'photo'])->whereNumber(['visit', 'photo'])->middleware('can:viewField,visit')->name('visits.photos.image');
    });

    // Sampling plans and the schedule. Who may write a draft is said by the policy; the services
    // refuse a change to a plan that is not a draft any more (visits excepted).
    Route::get('sampling-visits', [VisitController::class, 'index'])->name('sampling-visits.index');
    Route::prefix('sampling-plans')->name('sampling-plans.')->whereNumber(['plan', 'point', 'visit'])->scopeBindings()->group(function () {
        Route::get('/', [PlanController::class, 'index'])->name('index');
        Route::get('sample-size', [PlanController::class, 'sampleSize'])->name('sample-size');

        Route::prefix('{plan}')->group(function () {
            Route::middleware('can:view,plan')->group(function () {
                Route::get('/', [PlanController::class, 'show'])->name('show');
                Route::get('strata', [PlanController::class, 'zones'])->name('strata.index');
                Route::get('exclusions', [PlanController::class, 'zones'])->name('exclusions.index');
                Route::get('map', [PlanController::class, 'map'])->name('map');
                Route::get('generate', [PlanController::class, 'generation'])->name('generation');
                Route::get('points', [PlanPointController::class, 'index'])->name('points.index');
                Route::get('visits', [VisitController::class, 'index'])->name('visits.index');
                Route::get('versions', [PlanController::class, 'versions'])->name('versions.index');
                Route::get('history', [PlanController::class, 'history'])->name('history');
                Route::get('export', PlanExportController::class)->name('export');
            });
            Route::middleware('can:update,plan')->group(function () {
                Route::put('/', [PlanController::class, 'update'])->name('update');
                Route::put('strata', [PlanController::class, 'saveZones'])->name('strata.update');
                Route::put('exclusions', [PlanController::class, 'saveZones'])->name('exclusions.update');
                Route::post('check', [PlanController::class, 'check'])->name('check');
                Route::post('generate', [PlanController::class, 'generate'])->name('generate');
                Route::delete('generate', [PlanController::class, 'cancelGeneration'])->name('generate.cancel');
                Route::post('points', [PlanPointController::class, 'store'])->name('points.store');
                Route::post('points/decide', [PlanPointController::class, 'decide'])->name('points.decide');
                Route::post('points/suggest', [PlanPointController::class, 'suggest'])->name('points.suggest');
                Route::put('points/{point}', [PlanPointController::class, 'update'])->name('points.update');
                Route::post('points/{point}/replace', [PlanPointController::class, 'replace'])->name('points.replace');
                Route::post('versions', [PlanController::class, 'storeVersion'])->name('versions.store');
            });
            Route::middleware('can:managePlan,plan')->group(function () {
                Route::post('approve', [PlanController::class, 'approve'])->name('approve');
                Route::post('archive', [PlanController::class, 'archive'])->name('archive');
                Route::post('restore', [PlanController::class, 'restore'])->name('restore');
                Route::post('create-sites', [PlanPointController::class, 'createSites'])->name('create-sites');
                Route::post('visits', [VisitController::class, 'store'])->name('visits.store');
                Route::put('visits/{visit}', [VisitController::class, 'update'])->name('visits.update');
            });
            // Its team may do this too.
            Route::put('visits/{visit}/status', [VisitController::class, 'report'])->middleware('can:reportVisit,visit')->name('visits.status');
        });
    });

    foreach (array_diff(ResearchModules::NAMES, ['projects', 'sampling-sites', 'samples']) as $module) {
        Route::controller(RecordController::class)->prefix($module)->name("{$module}.")->group(function () use ($module) {
            Route::get('export', 'export')->defaults('module', $module)->name('export');
            // Laboratories and published methods have pages and rules of their own, above.
            if (in_array($module, ['laboratories', 'analytical-methods'], true)) {
                return;
            }
            Route::get('/', 'index')->defaults('module', $module)->name('index');
            if ($module === 'instruments') {
                return;
            }
            Route::get('{id}', 'show')->defaults('module', $module)->name('show');
            Route::put('{id}', 'update')->defaults('module', $module)->name('update');
            Route::delete('{id}', 'destroy')->defaults('module', $module)->name('destroy');
            if (! in_array($module, ResearchModules::CREATED_ELSEWHERE, true)) {
                Route::post('/', 'store')->defaults('module', $module)->name('store');
            }
        });
    }

    Route::post('measurements/import', [ImportController::class, 'measurements'])->name('measurements.import');

    Route::controller(WorkflowController::class)->group(function () {
        Route::post('measurements/{id}/sign-off', 'signOff')->name('measurements.sign-off');
        Route::post('measurements/{id}/review', 'reviewMeasurement')->name('measurements.review');
        Route::post('qaqc-records/{id}/review', 'reviewQuality')->name('qaqc-records.review');
        Route::post('tasks/{id}/done', 'completeTask')->name('tasks.done');
        Route::post('reports', 'storeReport')->name('reports.store');
        Route::post('reports/{id}/refresh', 'refreshReport')->name('reports.refresh');
        Route::post('reports/{id}/submit', 'submitReport')->name('reports.submit');
        Route::post('reports/{id}/review', 'reviewReport')->name('reports.review');
        Route::get('reports/{id}/export', 'exportReport')->name('reports.download');
        Route::post('datasets', 'storeDataset')->name('datasets.store');
        Route::post('datasets/{id}/versions', 'storeVersion')->name('datasets.versions.store');
        Route::get('datasets/{id}/download', 'download')->name('datasets.download');
    });

    Route::controller(AnalysisController::class)->group(function () {
        Route::post('analyses', 'store')->name('analyses.store');
        Route::post('analyses/{id}/run', 'run')->name('analyses.run');
        Route::post('index-runs', 'indices')->name('index-runs.store');
        Route::get('compare', 'compare')->name('compare');
        Route::get('gis', 'map')->name('gis.show');
        Route::get('gis/export', 'exportMap')->name('gis.export');
    });

    Route::controller(WorkspaceController::class)->group(function () {
        Route::get('research/summary', 'summary')->name('research.summary');
        Route::get('research/overview', 'overview')->name('research.overview');
        Route::get('reviews', 'reviews')->name('reviews.index');
        Route::get('anomalies', 'anomalies')->name('anomalies.index');
        Route::get('notifications', 'notifications')->name('notifications.index');
        Route::post('notifications/read', 'readNotifications')->name('notifications.read');
        Route::get('papers', 'papers')->middleware('throttle:papers')->name('papers.index');
    });
});

// Unknown paths under /api/v1 return a JSON 404 from the exception renderer.
