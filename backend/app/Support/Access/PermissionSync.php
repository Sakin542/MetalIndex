<?php

namespace App\Support\Access;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Brings the permissions table in line with the catalogue. Safe to run any
 * number of times:
 *
 * - texts and availability labels are refreshed,
 * - a role receives its full defaults once, the first time it is seen,
 * - later runs only add permissions that are new in the catalogue,
 *   so changes made by an administrator are never overwritten.
 */
final class PermissionSync
{
    public function sync(): void
    {
        DB::transaction(function () {
            $new = [];

            foreach (PermissionCatalogue::all() as $row) {
                $permission = Permission::query()->updateOrCreate(['slug' => $row['slug']], $row);

                if ($permission->wasRecentlyCreated) {
                    $new[] = $row['slug'];
                }
            }

            $ids = Permission::query()->pluck('id', 'slug');

            foreach (UserRole::assignable() as $case) {
                $role = Role::query()->where('slug', $case->value)->firstOrFail();
                $defaults = PermissionCatalogue::defaultsFor($case);

                if ($role->permissions_initialized_at === null) {
                    $role->permissions()->sync($ids->only($defaults)->values()->all());
                    $role->forceFill(['permissions_initialized_at' => now()])->save();
                } else {
                    $role->permissions()->syncWithoutDetaching(
                        $ids->only(array_intersect($defaults, $new))->values()->all(),
                    );
                }
            }
        });
    }
}
