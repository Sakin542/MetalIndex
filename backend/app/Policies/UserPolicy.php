<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * What one user may do to another. Every rule needs the matching permission;
 * on top of that come the Admin protection rules:
 *
 * - only an Admin may act on an Admin,
 * - nobody changes their own role or blocks their own account.
 */
class UserPolicy
{
    public function update(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.update');
    }

    public function assignRole(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.assign_role', 'You cannot change your own role.');
    }

    public function activate(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.activate');
    }

    public function suspend(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.suspend', 'You cannot suspend your own account.');
    }

    public function deactivate(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.deactivate', 'You cannot deactivate your own account.');
    }

    public function forceLogout(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.force_logout', 'Use Log out to end your own session.');
    }

    public function sendPasswordReset(User $actor, User $target): Response
    {
        return $this->check($actor, $target, 'users.send_password_reset');
    }

    public function viewPhoto(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->hasPermission('users.view');
    }

    private function check(User $actor, User $target, string $permission, ?string $notOnSelf = null): Response
    {
        return match (true) {
            ! $actor->hasPermission($permission) => Response::deny('You are not authorized to perform this action.'),
            $notOnSelf !== null && $actor->is($target) => Response::deny($notOnSelf),
            $target->isAdmin() && ! $actor->isAdmin() => Response::deny('Only an administrator can manage an administrator account.'),
            default => Response::allow(),
        };
    }
}
