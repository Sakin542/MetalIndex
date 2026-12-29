<?php

use App\Support\Access\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 15: who prints labels, records custody and replaces codes. A new installation gets
 * this from PermissionCatalogue; one that exists already gets it here.
 */
return new class extends Migration
{
    private const GRANTS = [
        'samples.track' => ['admin', 'project_manager', 'researcher', 'lab_analyst'],
        'samples.manage_codes' => ['admin', 'project_manager'],
        'samples.print_labels' => ['admin', 'project_manager', 'researcher', 'lab_analyst'],
    ];

    private const NEW = ['samples.track', 'samples.manage_codes'];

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
        $labels = DB::table('permissions')->where('slug', 'samples.print_labels')->value('id');
        DB::table('permission_role')->where('permission_id', $labels)->whereIn('role_id', DB::table('roles')->whereIn('slug', ['project_manager', 'lab_analyst'])->pluck('id'))->delete();
        $new = DB::table('permissions')->whereIn('slug', self::NEW)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $new)->delete();
        DB::table('permissions')->whereIn('id', $new)->delete();
    }
};
