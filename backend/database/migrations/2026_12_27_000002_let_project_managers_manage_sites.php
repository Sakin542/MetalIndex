<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 10: Project Managers register, edit, archive and delete sites. A new installation
 * gets this from PermissionCatalogue; roles that exist already only get it here.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['sampling_sites.create', 'sampling_sites.update', 'sampling_sites.delete'];

    public function up(): void
    {
        $role = DB::table('roles')->where('slug', 'project_manager')->whereNotNull('permissions_initialized_at')->value('id');
        if ($role === null) {
            return;
        }
        foreach (DB::table('permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id') as $permission) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('permission_role')->whereIn('role_id', DB::table('roles')->where('slug', 'project_manager')->select('id'))
            ->whereIn('permission_id', DB::table('permissions')->whereIn('slug', self::PERMISSIONS)->select('id'))->delete();
    }
};
