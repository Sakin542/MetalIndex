<?php

use App\Support\Access\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 11: everybody may look at sampling plans, and researchers and Project Managers draft
 * them. A new installation gets this from PermissionCatalogue; one that exists already gets it here.
 */
return new class extends Migration
{
    private const GRANTS = [
        'sampling_plans.view' => ['admin', 'project_manager', 'researcher', 'lab_analyst', 'viewer'],
        'sampling_plans.create' => ['admin', 'project_manager', 'researcher'],
    ];

    public function up(): void
    {
        $roles = DB::table('roles')->whereNotNull('permissions_initialized_at')->pluck('id', 'slug');
        if ($roles->isEmpty()) {
            return;
        }
        foreach (PermissionCatalogue::all() as $row) {
            if (str_starts_with($row['slug'], 'sampling_plans.')) {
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
