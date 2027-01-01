<?php

use App\Support\Access\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 18: who adds and proposes metals of an organization. Changing the standard metals stays with the administrator. A new installation gets
 * this from PermissionCatalogue; one that exists already gets it here.
 */
return new class extends Migration
{
    private const GRANTS = [
        'metals.create' => ['admin', 'project_manager'],
        'metals.propose' => ['admin', 'project_manager', 'researcher', 'lab_analyst'],
        // Only their texts are new.
        'metals.manage' => ['admin'],
        'units.manage' => ['admin'],
    ];

    private const NEW = ['metals.create', 'metals.propose'];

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
        $new = DB::table('permissions')->whereIn('slug', self::NEW)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $new)->delete();
        DB::table('permissions')->whereIn('id', $new)->delete();
    }
};
