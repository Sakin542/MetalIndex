<?php

use App\Support\Access\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Existing accounts keep access: every user ends up with exactly one of the
 * five platform roles, and nobody gains rights they did not have.
 *
 *   super_admin -> admin     (same powers)
 *   reviewer    -> viewer    (read access; an Admin can grant a higher role)
 *   several     -> the most powerful one
 *   none        -> viewer
 *
 * The previous roles of every changed user are written to the activity log.
 */
return new class extends Migration
{
    private const REPLACED_BY = ['super_admin' => 'admin', 'reviewer' => 'viewer'];

    private const MOST_POWERFUL_FIRST = ['admin', 'project_manager', 'researcher', 'lab_analyst', 'viewer'];

    public function up(): void
    {
        $roleIds = DB::table('roles')->pluck('id', 'slug');

        DB::table('users')->select('id')->orderBy('id')->chunkById(500, function ($users) use ($roleIds) {
            $held = DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->whereIn('role_user.user_id', $users->pluck('id'))
                ->get(['role_user.user_id', 'roles.slug'])
                ->groupBy('user_id');

            foreach ($users as $user) {
                $old = ($held[$user->id] ?? collect())->pluck('slug')->sort()->values()->all();
                $mapped = array_map(fn (string $slug) => self::REPLACED_BY[$slug] ?? $slug, $old);
                $new = collect(self::MOST_POWERFUL_FIRST)->first(fn ($slug) => in_array($slug, $mapped, true)) ?? 'viewer';

                if ($old === [$new]) {
                    continue;
                }

                $now = now();
                DB::transaction(function () use ($user, $old, $new, $roleIds, $now) {
                    DB::table('role_user')->where('user_id', $user->id)->where('role_id', '!=', $roleIds[$new])->delete();
                    DB::table('role_user')->insertOrIgnore([
                        'role_id' => $roleIds[$new], 'user_id' => $user->id, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('activity_logs')->insert([
                        'action' => 'role_changed',
                        'module' => 'users',
                        'description' => 'Role updated by the STEP 06 migration to a single platform role',
                        'reason' => 'STEP 06: five platform roles, one per user',
                        'subject_type' => 'user',
                        'subject_id' => $user->id,
                        'old_values' => json_encode(['roles' => $old]),
                        'new_values' => json_encode(['role' => $new]),
                        'created_at' => $now,
                    ]);
                });
            }
        });

        // An installation that is already in use needs the new permissions right away,
        // or its administrators would be locked out until someone runs the seeder.
        // Fresh installations get them from PermissionSeeder.
        if (DB::table('users')->exists() || DB::table('permissions')->exists()) {
            app(PermissionSync::class)->sync();
        }
    }

    public function down(): void
    {
        // Not reversible automatically: the previous roles are in activity_logs.old_values.
    }
};
