<?php

namespace Database\Seeders;

use App\Support\Access\PermissionSync;
use Illuminate\Database\Seeder;

/**
 * Permission catalogue and the default permissions of each role
 * (App\Support\Access\PermissionCatalogue).
 *
 * Safe to run more than once: it adds new permissions but never overwrites
 * changes an administrator made to a role.
 */
class PermissionSeeder extends Seeder
{
    public function run(PermissionSync $permissions): void
    {
        $this->call(RoleSeeder::class);

        $permissions->sync();
    }
}
