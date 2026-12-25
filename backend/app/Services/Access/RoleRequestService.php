<?php

namespace App\Services\Access;

use App\Enums\RoleRequestStatus;
use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\RoleRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Users ask for a higher role; an administrator decides.
 */
class RoleRequestService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function create(User $user, UserRole $role, string $reason): RoleRequest
    {
        return DB::transaction(function () use ($user, $role, $reason) {
            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $current = $user->primaryRole() ?? UserRole::Viewer;

            if (! in_array($role, $current->requestable(), true)) {
                throw ApiException::unprocessable('You cannot request this role.', ['role' => ['Choose a role above your current one.']]);
            }

            if (RoleRequest::query()->where('open_user_id', $user->getKey())->exists()) {
                throw ApiException::conflict('You already have an open role request.');
            }

            $request = RoleRequest::query()->create([
                'user_id' => $user->getKey(),
                'open_user_id' => $user->getKey(),
                'current_role_id' => $this->roleId($current),
                'requested_role_id' => $this->roleId($role),
                'reason' => $reason,
            ]);

            $this->activity->log(
                'role_requests', 'role_requested', "{$user->name} asked for the {$role->label()} role",
                $user, ['role' => $current->value], ['role' => $role->value], $reason, $user,
            );

            return $request;
        });
    }

    public function approve(User $reviewer, RoleRequest $request, ?string $note): RoleRequest
    {
        return $this->decide($reviewer, $request, RoleRequestStatus::Approved, $note, function (User $user, UserRole $role) use ($reviewer, $request) {
            $current = $user->primaryRole() ?? UserRole::Viewer;

            if ($user->isBlocked()) {
                throw ApiException::conflict('This account is blocked. Activate it first or reject the request.');
            }

            // A role chosen at registration waits until the address is known to be theirs.
            if (! $user->hasVerifiedEmail()) {
                throw ApiException::conflict("{$user->name} has not verified their email address yet.");
            }

            // The role may have changed since the request was made.
            if (! in_array($role, $current->requestable(), true)) {
                throw ApiException::conflict("{$user->name} is now {$current->label()}, so this request no longer applies. Please reject it.");
            }

            $user->setRole($role);
            $this->activity->log(
                'users', 'role_changed', "Changed the role of {$user->name} from {$current->label()} to {$role->label()}",
                $user, ['role' => $current->value], ['role' => $role->value], 'Role request: '.mb_substr($request->reason, 0, 480), $reviewer,
            );
        });
    }

    public function reject(User $reviewer, RoleRequest $request, string $note): RoleRequest
    {
        return $this->decide($reviewer, $request, RoleRequestStatus::Rejected, $note);
    }

    private function decide(User $reviewer, RoleRequest $request, RoleRequestStatus $status, ?string $note, ?callable $apply = null): RoleRequest
    {
        return DB::transaction(function () use ($reviewer, $request, $status, $note, $apply) {
            Role::lockAdminChanges();
            $request = RoleRequest::query()->with('requestedRole')->lockForUpdate()->findOrFail($request->getKey());

            if ($request->status !== RoleRequestStatus::Pending) {
                throw ApiException::conflict('This request was already '.$request->status->value.'.');
            }

            if ($request->user_id === $reviewer->getKey()) {
                throw ApiException::forbidden('You cannot decide on your own request.');
            }

            $user = User::query()->lockForUpdate()->findOrFail($request->user_id);
            $role = UserRole::from($request->requestedRole->slug);

            if ($apply !== null) {
                $apply($user, $role);
            }

            $request->forceFill([
                'status' => $status,
                'open_user_id' => null,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            $this->activity->log(
                'role_requests', 'role_request_'.$status->value,
                ucfirst($status->value)." the request of {$user->name} for the {$role->label()} role",
                $user, null, ['role' => $role->value], $note === null ? null : mb_substr($note, 0, 500), $reviewer,
            );

            return $request;
        });
    }

    private function roleId(UserRole $role): int
    {
        return Role::query()->where('slug', $role->value)->valueOrFail('id');
    }
}
