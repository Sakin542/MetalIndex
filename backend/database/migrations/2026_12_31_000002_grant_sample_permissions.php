<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 14: Project Managers create, correct and import samples too. A new installation gets
 * this from PermissionCatalogue; one that exists already gets it here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = DB::table('roles')->where('slug', 'project_manager')->whereNotNull('permissions_initialized_at')->value('id');
        foreach ($role === null ? [] : $this->permissions() as $permission) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('permission_role')->where('role_id', DB::table('roles')->where('slug', 'project_manager')->value('id'))->whereIn('permission_id', $this->permissions())->delete();
    }

    private function permissions(): array
    {
        return DB::table('permissions')->whereIn('slug', ['samples.create', 'samples.update', 'samples.delete', 'field_data.import'])->pluck('id')->all();
    }
};
