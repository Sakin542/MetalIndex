<?php

namespace App\Services\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\SessionService;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Role and status changes of user accounts. Every change is logged.
 *
 * Changes run one at a time: each transaction first locks the Admin row of the
 * roles table. Two administrators who demote each other at the same moment are
 * therefore handled one after the other, and the second one is refused.
 */
class UserAccessService
{
    public const LAST_ADMIN = 'This is the last active administrator. Make someone else an administrator first.';

    public function __construct(
        private readonly SessionService $sessions,
        private readonly PasswordResetService $passwords,
        private readonly ActivityLogger $activity,
    ) {}

    public function changeRole(User $actor, User $target, UserRole $role, ?string $reason = null): User
    {
        return $this->change($actor, $target, 'assignRole', function (User $user) use ($actor, $role, $reason) {
            $old = $user->primaryRole();

            if ($old === $role) {
                throw ApiException::conflict("{$user->name} already has the {$role->label()} role.");
            }

            if ($role === UserRole::Admin && ! $actor->isAdmin()) {
                throw ApiException::forbidden('Only an administrator can appoint an administrator.');
            }

            if ($old === UserRole::Admin) {
                $this->ensureAnotherAdminRemains($user);
            }

            $user->setRole($role);

            $this->activity->log(
                'users', 'role_changed',
                sprintf('Changed the role of %s from %s to %s', $user->name, $old?->label() ?? 'none', $role->label()),
                $user, ['role' => $old?->value], ['role' => $role->value], $reason, $actor,
            );
        });
    }

    public function activate(User $actor, User $target, ?string $reason = null): User
    {
        return $this->change($actor, $target, 'activate', function (User $user) use ($actor, $reason) {
            if ($user->status === UserStatus::Active) {
                throw ApiException::conflict('This account is already active.');
            }

            $this->setStatus($actor, $user, UserStatus::Active, $reason, null, 'activated', 'Activated');
        });
    }

    public function suspend(User $actor, User $target, string $reason, ?Carbon $until = null): User
    {
        return $this->change($actor, $target, 'suspend', function (User $user) use ($actor, $reason, $until) {
            if ($user->status === UserStatus::Deactivated) {
                throw ApiException::conflict('This account is deactivated. Activate it before suspending it.');
            }

            $this->ensureAnotherAdminRemains($user);
            $this->setStatus($actor, $user, UserStatus::Suspended, $reason, $until, 'suspended', 'Suspended');
            $this->sessions->revokeAccess($user);
        });
    }

    public function deactivate(User $actor, User $target, string $reason): User
    {
        return $this->change($actor, $target, 'deactivate', function (User $user) use ($actor, $reason) {
            if ($user->status === UserStatus::Deactivated) {
                throw ApiException::conflict('This account is already deactivated.');
            }

            $this->ensureAnotherAdminRemains($user);
            $this->setStatus($actor, $user, UserStatus::Deactivated, $reason, null, 'deactivated', 'Deactivated');
            $this->sessions->revokeAccess($user);
        });
    }

    public function forceLogout(User $actor, User $target, ?string $reason = null): void
    {
        $this->sessions->requireDatabaseSessions();

        $this->change($actor, $target, 'forceLogout', function (User $user) use ($actor, $reason) {
            $this->sessions->revokeAccess($user);
            $this->activity->log('users', 'forced_logout', "Signed {$user->name} out of all devices", $user, reason: $reason, actor: $actor);
        });
    }

    public function sendPasswordReset(User $actor, User $target): void
    {
        if ($target->isBlocked()) {
            throw ApiException::conflict('This account is blocked. Activate it before sending a password reset link.');
        }

        $this->passwords->sendResetLinkNow($target);
        $this->activity->log('users', 'password_reset_sent', "Sent a password reset link to {$target->name}", $target, actor: $actor);
    }

    /** @param  array<string, mixed>  $attributes */
    public function updateProfile(User $actor, User $target, array $attributes): User
    {
        return DB::transaction(function () use ($actor, $target, $attributes) {
            $target->fill($attributes);
            $changed = array_keys($target->getDirty());

            if ($changed !== []) {
                $old = collect($target->getOriginal())->only($changed)->all();
                $target->save();
                $this->activity->log(
                    'users', 'profile_updated', "Edited the profile of {$target->name}",
                    $target, $old, $target->only($changed), actor: $actor,
                );
            }

            return $target;
        });
    }

    /**
     * Lets a user back in once the end date of a suspension has passed. Runs at
     * login, on authenticated requests and every few minutes in the scheduler.
     */
    public function liftSuspensionIfEnded(User $user): User
    {
        if (! $user->suspensionHasEnded()) {
            return $user;
        }

        DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($locked->suspensionHasEnded()) {
                $status = $locked->hasVerifiedEmail() ? UserStatus::Active : UserStatus::Pending;
                $old = $this->statusValues($locked);

                $locked->forceFill([
                    'status' => $status,
                    'status_reason' => null,
                    'suspended_until' => null,
                    'status_changed_at' => now(),
                    'status_changed_by' => null,
                ])->save();

                $this->activity->system(
                    'users', 'suspension_ended', "The suspension of {$locked->name} reached its end date",
                    $locked, $old, $this->statusValues($locked),
                );
            }
        });

        return $user->refresh();
    }

    /** At least one other Admin who can really sign in and use the admin pages. */
    private function ensureAnotherAdminRemains(User $user): void
    {
        if (! $user->isAdmin()) {
            return;
        }

        $another = User::query()
            ->withRole(UserRole::Admin)
            ->where('status', UserStatus::Active)
            ->whereNotNull('email_verified_at')
            ->whereKeyNot($user->getKey())
            ->exists();

        if (! $another) {
            throw ApiException::conflict(self::LAST_ADMIN);
        }
    }

    /**
     * Runs a change on a fresh, locked copy of the target after checking again,
     * inside the lock, that the actor is still allowed to make it.
     *
     * @param  Closure(User): void  $callback
     */
    private function change(User $actor, User $target, string $ability, Closure $callback): User
    {
        return DB::transaction(function () use ($actor, $target, $ability, $callback) {
            Role::lockAdminChanges();

            $user = User::query()->lockForUpdate()->findOrFail($target->getKey());
            $freshActor = User::query()->findOrFail($actor->getKey());

            if ($freshActor->isBlocked()) {
                throw ApiException::forbidden('Your account can no longer make this change.');
            }

            Gate::forUser($freshActor)->authorize($ability, $user);
            $callback($user);

            return $user;
        });
    }

    private function setStatus(User $actor, User $user, UserStatus $status, ?string $reason, ?Carbon $until, string $action, string $verb): void
    {
        $old = $this->statusValues($user);

        $user->forceFill([
            'status' => $status,
            'status_reason' => $status === UserStatus::Active ? null : $reason,
            // Eloquent stores the wall-clock time, so convert to the application's timezone first.
            'suspended_until' => $until?->copy()->setTimezone(config('app.timezone')),
            'status_changed_at' => now(),
            'status_changed_by' => $actor->getKey(),
        ])->save();

        $this->activity->log('users', $action, "{$verb} the account of {$user->name}", $user, $old, $this->statusValues($user), $reason, $actor);
    }

    /** @return array<string, string|null> */
    private function statusValues(User $user): array
    {
        return array_filter([
            'status' => $user->status->value,
            'suspended_until' => $user->suspended_until?->toIso8601String(),
        ]);
    }
}
