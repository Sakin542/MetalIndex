<?php

namespace App\Services\Access;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\PermissionCatalogue;
use Illuminate\Support\Facades\DB;

/**
 * Edits what a role may do. Nothing is cached, so changes apply to the next
 * request of every user with that role.
 */
class RolePermissionService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  list<string>  $slugs
     * @param  list<string>|null  $loaded  What the editor started from; refused if the role changed since
     */
    public function update(User $actor, Role $role, array $slugs, ?string $reason = null, ?array $loaded = null): Role
    {
        return $this->apply($actor, $role, $slugs, 'permissions_updated', "Changed the permissions of the {$role->name} role", $reason, $loaded);
    }

    public function reset(User $actor, Role $role, ?string $reason = null): Role
    {
        return $this->apply(
            $actor, $role, PermissionCatalogue::defaultsFor($role->systemRole()),
            'permissions_reset', "Reset the permissions of the {$role->name} role to the defaults", $reason,
        );
    }

    /**
     * @param  list<string>  $slugs
     * @param  list<string>|null  $loaded
     */
    private function apply(User $actor, Role $role, array $slugs, string $action, string $description, ?string $reason, ?array $loaded = null): Role
    {
        $this->ensureAllowed($role, $slugs);

        return DB::transaction(function () use ($actor, $role, $slugs, $action, $description, $reason, $loaded) {
            $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            $old = $role->permissions()->pluck('slug')->all();

            if ($loaded !== null && (array_diff($loaded, $old) !== [] || array_diff($old, $loaded) !== [])) {
                throw ApiException::conflict('Another administrator changed this role in the meantime. The current permissions were loaded; please make your change again.');
            }

            $added = array_values(array_diff($slugs, $old));
            $removed = array_values(array_diff($old, $slugs));

            if ($added !== [] || $removed !== []) {
                $role->permissions()->sync(Permission::query()->whereIn('slug', $slugs)->pluck('id')->all());
                $role->forceFill(['permissions_initialized_at' => $role->permissions_initialized_at ?? now()])->save();

                $this->activity->log('roles', $action, $description, $role, ['removed' => $removed], ['added' => $added], $reason, $actor);
            }

            return $role->load('permissions');
        });
    }

    /** @param  list<string>  $slugs */
    private function ensureAllowed(Role $role, array $slugs): void
    {
        if ($role->slug === UserRole::Admin->value) {
            $missing = array_values(array_diff(PermissionCatalogue::ADMIN_LOCKED, $slugs));

            if ($missing !== []) {
                throw ApiException::unprocessable(
                    'Administrators must keep access to user and role management.',
                    ['permissions' => ['The Administrator role cannot lose: '.implode(', ', $missing).'.']],
                );
            }

            return;
        }

        $forbidden = array_values(array_intersect(PermissionCatalogue::ADMIN_ONLY, $slugs));

        if ($forbidden !== []) {
            throw ApiException::unprocessable(
                'Only administrators can edit role permissions.',
                ['permissions' => ['Only the Administrator role can have: '.implode(', ', $forbidden).'.']],
            );
        }
    }
}
