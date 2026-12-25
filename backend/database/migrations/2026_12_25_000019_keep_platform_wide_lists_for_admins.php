<?php

use App\Support\Access\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The lists of all users, all activity and all sign-ins show people of every
 * organization, so only the Admin role keeps them. Other roles lose them; each
 * removal is in the activity log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('permissions')->exists()) {
            return;
        }

        app(PermissionSync::class)->sync();

        $granted = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->where('roles.slug', '!=', 'admin')
            ->where(fn ($q) => $q->where('permissions.slug', 'like', 'users.%')
                ->orWhere('permissions.slug', 'like', 'activity_logs.%')
                ->orWhereIn('permissions.slug', ['login_history.view', 'role_requests.review']))
            ->get(['permission_role.permission_id', 'permission_role.role_id', 'permissions.slug', 'roles.name'])
            ->groupBy('role_id');

        foreach ($granted as $roleId => $rows) {
            DB::table('permission_role')->where('role_id', $roleId)->whereIn('permission_id', $rows->pluck('permission_id'))->delete();
            DB::table('activity_logs')->insert([
                'action' => 'role_permissions_changed',
                'module' => 'roles',
                'description' => "Lists of people from every organization were removed from {$rows[0]->name} (STEP 08 migration)",
                'subject_type' => 'role',
                'subject_id' => $roleId,
                'old_values' => json_encode(['permissions' => $rows->pluck('slug')->all()]),
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Permissions can be given back under Roles; the log says which.
    }
};
