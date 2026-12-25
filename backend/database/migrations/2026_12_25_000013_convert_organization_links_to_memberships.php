<?php

use App\Support\Access\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every users.organization_id becomes a membership with the role Member. Nobody
 * is made Owner: a platform Admin assigns the first Owner of these organizations
 * (GET /api/v1/organizations?owner=missing lists them).
 *
 * users.organization_id stays and now means "the organization last worked in".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('organization_id')
            ->select('id', 'name', 'organization_id', 'deleted_at')
            ->chunkById(500, function ($users) {
                foreach ($users as $user) {
                    $now = now();
                    $ended = $user->deleted_at !== null;

                    $added = DB::table('organization_members')->insertOrIgnore([
                        'organization_id' => $user->organization_id,
                        'user_id' => $user->id,
                        'role' => 'member',
                        'status' => $ended ? 'removed' : 'active',
                        'joined_at' => $now,
                        'ended_at' => $user->deleted_at,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($added === 1) {
                        DB::table('activity_logs')->insert([
                            'organization_id' => $user->organization_id,
                            'action' => 'member_joined',
                            'module' => 'organizations',
                            'description' => "The organization link of {$user->name} became a membership (STEP 07 migration)",
                            'subject_type' => 'user',
                            'subject_id' => $user->id,
                            'new_values' => json_encode(['role' => 'member']),
                            'created_at' => $now,
                        ]);
                    }
                }
            });

        // Installations already in use: the organizations.* permissions are now available.
        if (DB::table('permissions')->exists()) {
            app(PermissionSync::class)->sync();
            $this->keepPlatformAccessForAdmins();
        }
    }

    /** These permissions had no effect before; now they open every organization, so only Admin keeps them. */
    private function keepPlatformAccessForAdmins(): void
    {
        $granted = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->where('permissions.slug', 'like', 'organizations.%')
            ->where('roles.slug', '!=', 'admin')
            ->get(['permission_role.permission_id', 'permission_role.role_id', 'permissions.slug', 'roles.name'])
            ->groupBy('role_id');

        foreach ($granted as $roleId => $rows) {
            DB::table('permission_role')->where('role_id', $roleId)->whereIn('permission_id', $rows->pluck('permission_id'))->delete();
            DB::table('activity_logs')->insert([
                'action' => 'role_permissions_changed',
                'module' => 'roles',
                'description' => "Platform-wide organization permissions were removed from {$rows[0]->name} (STEP 07 migration)",
                'subject_type' => 'role',
                'subject_id' => $roleId,
                'old_values' => json_encode(['permissions' => $rows->pluck('slug')->all()]),
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: users.organization_id was not changed.
    }
};
