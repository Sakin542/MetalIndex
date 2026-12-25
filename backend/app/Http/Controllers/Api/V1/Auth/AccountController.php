<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Access\RoleController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ListLoginHistoryRequest;
use App\Http\Requests\Auth\ChangeEmailRequest;
use App\Http\Requests\Auth\UploadPhotoRequest;
use App\Http\Resources\LoginHistoryResource;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Permission;
use App\Repositories\AccessLogRepository;
use App\Services\Access\ProfileService;
use App\Services\Auth\SessionService;
use App\Support\Organizations\SettingsCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What every signed-in user can see and change about their own account. */
class AccountController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly SessionService $sessions,
    ) {}

    /** GET /auth/access: what my role allows, grouped. */
    public function access(Request $request): JsonResponse
    {
        $permissions = Permission::query()->whereIn('slug', $request->user()->permissionSlugs())->orderBy('id')->get();

        return ApiResponse::success(['groups' => RoleController::groups($permissions)], 'Access retrieved successfully');
    }

    /** GET /auth/preferences: NULL = as the organization shows it. */
    public function preferences(Request $request): JsonResponse
    {
        return ApiResponse::success($request->user()->ownPreferences(), 'Preferences retrieved successfully');
    }

    /** PUT /auth/preferences: only the values that are sent change. For display only; stored results never change. */
    public function updatePreferences(Request $request): JsonResponse
    {
        $rules = array_intersect_key(SettingsCatalogue::rules(), array_flip(SettingsCatalogue::PREFERENCES));
        $values = $request->validate(array_map(fn (array $rule) => ['sometimes', 'nullable', ...$rule], $rules));
        $request->user()->preferences()->updateOrCreate([], $values);

        return ApiResponse::success($request->user()->unsetRelation('preferences')->ownPreferences(), 'Your preferences were saved.');
    }

    /** GET /auth/login-history */
    public function loginHistory(ListLoginHistoryRequest $request, AccessLogRepository $logs): JsonResponse
    {
        return ApiResponse::paginated(
            $logs->logins(['user_id' => $request->user()->getKey()])->paginate($request->perPage())->withQueryString(),
            LoginHistoryResource::class,
            'Login history retrieved successfully',
        );
    }

    /** GET /auth/devices */
    public function devices(Request $request): JsonResponse
    {
        return ApiResponse::success(
            $this->sessions->devices($request->user(), $request->hasSession() ? $request->session()->getId() : null),
            'Devices retrieved successfully',
        );
    }

    /** DELETE /auth/devices/{device} */
    public function endDevice(Request $request, string $device): JsonResponse
    {
        $this->sessions->endDevice($request, $request->user(), $device);

        return ApiResponse::success(null, 'The device was signed out.');
    }

    /** DELETE /auth/devices */
    public function endOtherDevices(Request $request): JsonResponse
    {
        $this->sessions->endOtherDevices($request, $request->user());

        return ApiResponse::success(null, 'All other devices were signed out.');
    }

    /** POST /auth/profile/photo */
    public function uploadPhoto(UploadPhotoRequest $request): JsonResponse
    {
        $user = $this->profiles->storePhoto($request->user(), $request->file('photo'));

        return ApiResponse::success(['user' => new UserResource($user)], 'Photo updated.');
    }

    /** DELETE /auth/profile/photo */
    public function deletePhoto(Request $request): JsonResponse
    {
        return ApiResponse::success(['user' => new UserResource($this->profiles->deletePhoto($request->user()))], 'Photo removed.');
    }

    /** POST /auth/email */
    public function changeEmail(ChangeEmailRequest $request): JsonResponse
    {
        $user = $this->profiles->requestEmailChange($request->user(), $request->validated('email'));

        return ApiResponse::success(
            ['user' => new UserResource($user)],
            "We sent a link to {$user->pending_email}. Your email address changes when you open it.",
        );
    }

    /** DELETE /auth/email */
    public function cancelEmailChange(Request $request): JsonResponse
    {
        return ApiResponse::success(
            ['user' => new UserResource($this->profiles->cancelEmailChange($request->user()))],
            'The email change was cancelled.',
        );
    }

    /** GET /auth/email/change/{id}/{hash} (public, signed) */
    public function confirmEmailChange(Request $request, string $id, string $hash): JsonResponse
    {
        $this->profiles->confirmEmailChange($request, $id, $hash);

        return ApiResponse::success(null, 'Your email address has been changed. Use it the next time you log in.');
    }
}
