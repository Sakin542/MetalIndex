<?php

use App\Support\Access\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 12: who uploads and manages map layers of a project,
 * and who manages the shared ones. A new installation gets this from PermissionCatalogue; one that exists already gets it here.
 */
return new class extends Migration
{
    private const GRANTS = [
        'gis.layers.upload' => ['admin', 'project_manager', 'researcher'],
        'gis.layers.manage' => ['admin', 'project_manager'],
        'gis.system_layers.manage' => ['admin'],
    ];

    public function up(): void
    {
        $roles = DB::table('roles')->whereNotNull('permissions_initialized_at')->pluck('id', 'slug');
        if ($roles->isEmpty()) {
            return;
        }
        foreach (PermissionCatalogue::all() as $row) {
            if (isset(self::GRANTS[$row['slug']])) {
                DB::table('permissions')->updateOrInsert(['slug' => $row['slug']], [...$row, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (self::GRANTS as $slug => $names) {
            $permission = DB::table('permissions')->where('slug', $slug)->value('id');
            foreach ($roles->only($names) as $role) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('slug', array_keys(self::GRANTS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
