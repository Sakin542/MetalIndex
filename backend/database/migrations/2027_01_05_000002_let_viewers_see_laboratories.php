<?php

use App\Support\Access\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 19: everybody who reads data can see which laboratory made it. What laboratories.manage
 * means is now decided by the role in the laboratory, so only its text changes. A new
 * installation gets this from PermissionCatalogue.
 */
return new class extends Migration
{
    private const TEXTS = ['laboratories.view', 'laboratories.manage'];

    public function up(): void
    {
        $role = DB::table('roles')->whereNotNull('permissions_initialized_at')->where('slug', 'viewer')->value('id');
        if ($role === null) {
            return;
        }
        foreach (PermissionCatalogue::all() as $row) {
            in_array($row['slug'], self::TEXTS, true) && DB::table('permissions')->updateOrInsert(['slug' => $row['slug']], [...$row, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('permissions')->where('slug', 'laboratories.view')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('permission_role')->where('role_id', DB::table('roles')->where('slug', 'viewer')->value('id'))
            ->where('permission_id', DB::table('permissions')->where('slug', 'laboratories.view')->value('id'))->delete();
    }
};
