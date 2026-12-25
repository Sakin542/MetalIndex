<?php

namespace App\Http\Controllers\Api\V1\Access;

use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ChangeUserRoleRequest;
use App\Http\Requests\Access\ChangeUserStatusRequest;
use App\Http\Requests\Access\ListUsersRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\ManagedUserResource;
use App\Http\Responses\ApiResponse;
use App\Models\LoginHistory;
use App\Models\RoleRequest;
use App\Models\User;
use App\Models\UserInvitation;
use App\Repositories\UserRepository;
use App\Services\Access\ActivityLogger;
use App\Services\Access\ProfileService;
use App\Services\Access\UserAccessService;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /api/v1/users: user management. Routes check the permission and the policy
 * (App\Policies\UserPolicy); UserAccessService checks both again inside its lock.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserAccessService $access,
    ) {}

    public function index(ListUsersRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->users->query($request->filters())->paginate($request->perPage())->withQueryString(),
            ManagedUserResource::class,
            'Users retrieved successfully',
        );
    }

    /** GET /users/summary: numbers for the dashboard, only those the user may see. */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success([
            'users' => $this->users->counts(),
            'pending_role_requests' => $user->can('role_requests.review')
                ? RoleRequest::query()->whereNotNull('open_user_id')->count() : null,
            'open_invitations' => $user->can('users.invite')
                ? UserInvitation::query()->withStatus('pending')->count() : null,
            'failed_logins_24h' => $user->can('login_history.view')
                ? LoginHistory::query()->where('successful', false)->where('created_at', '>=', now()->subDay())->count() : null,
        ], 'Summary retrieved successfully');
    }

    public function export(ListUsersRequest $request, ActivityLogger $activity): StreamedResponse
    {
        $filters = array_filter($request->filters());
        $query = $this->users->query($filters);

        $activity->log('users', 'users_exported', 'Exported the user list as CSV', null, null, [
            'rows' => $query->count(), 'filters' => $filters,
        ]);

        return Csv::download(
            'metalindex-users-'.now()->format('Y-m-d').'.csv',
            ['ID', 'Name', 'Email', 'Email verified', 'Institution', 'Department', 'Country', 'Research field', 'ORCID iD', 'Role', 'Status', 'Last login', 'Created'],
            $query->lazy(500)->map(fn (User $user) => [
                $user->id, $user->name, $user->email, $user->hasVerifiedEmail() ? 'yes' : 'no', $user->affiliation,
                $user->department, $user->country, $user->research_field, $user->orcid, $user->primaryRole()?->label(),
                $user->status->value, $user->last_login_at?->toIso8601String(), $user->created_at?->toIso8601String(),
            ]),
        );
    }

    public function show(User $user): JsonResponse
    {
        return $this->respond($user, 'User retrieved successfully');
    }

    public function update(UpdateProfileRequest $request, User $user): JsonResponse
    {
        return $this->respond($this->access->updateProfile($request->user(), $user, $request->userAttributes()), 'User updated successfully');
    }

    public function changeRole(ChangeUserRoleRequest $request, User $user): JsonResponse
    {
        $user = $this->access->changeRole($request->user(), $user, $request->role(), $request->validated('reason'));

        return $this->respond($user, "{$user->name} is now {$request->role()->label()}.");
    }

    public function activate(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        return $this->respond($this->access->activate($request->user(), $user, $request->validated('reason')), 'The account is active.');
    }

    public function suspend(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        $user = $this->access->suspend($request->user(), $user, $request->validated('reason'), $request->suspendedUntil());

        return $this->respond($user, 'The account is suspended and signed out everywhere.');
    }

    public function deactivate(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        $user = $this->access->deactivate($request->user(), $user, $request->validated('reason'));

        return $this->respond($user, 'The account is deactivated and signed out everywhere. All data is kept.');
    }

    public function forceLogout(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        $this->access->forceLogout($request->user(), $user, $request->validated('reason'));

        return ApiResponse::success(null, "{$user->name} was signed out of all devices.");
    }

    public function sendPasswordReset(Request $request, User $user): JsonResponse
    {
        $this->access->sendPasswordReset($request->user(), $user);

        return ApiResponse::success(null, "A password reset link was sent to {$user->email}.");
    }

    /** GET /users/{user}/photo */
    public function photo(User $user): StreamedResponse
    {
        $disk = Storage::disk(ProfileService::DISK);
        abort_if($user->profile_photo_path === null || ! $disk->exists($user->profile_photo_path), 404);

        return $disk->response($user->profile_photo_path);
    }

    private function respond(User $user, string $message): JsonResponse
    {
        return ApiResponse::success(ManagedUserResource::detailed($user), $message);
    }
}
