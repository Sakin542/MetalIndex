<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\Facades\DB;
use App\Enums\UserRole;

return new class extends Migration
{
    public function up(): void
    {
        // STEP 04 stored one role per user in users.role. Copy each into
        // role_user before dropping the column, so no assignment is lost.
        $roleIds = DB::table('roles')->pluck('id', 'slug');
        $now = now();

        DB::table('users')->select(['id', 'role'])->orderBy('id')->chunkById(500, function ($users) use ($roleIds, $now) {
            $rows = [];
            foreach ($users as $user) {
                $roleId = $roleIds[$user->role] ?? $roleIds[UserRole::default()->value];
                $rows[] = ['role_id' => $roleId, 'user_id' => $user->id, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('role_user')->insertOrIgnore($rows);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default(UserRole::default()->value)->after('country')->index();
        });

        // Restore the most powerful role of each user.
        $ranked = collect(UserRole::cases())->sortBy(fn (UserRole $r) => $r->rank())->pluck('value')->all();
        $assignments = DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->get(['role_user.user_id', 'roles.slug'])
            ->groupBy('user_id');

        foreach ($assignments as $userId => $roles) {
            $slugs = $roles->pluck('slug')->all();
            $best = collect($ranked)->first(fn ($slug) => in_array($slug, $slugs, true)) ?? UserRole::default()->value;
            DB::table('users')->where('id', $userId)->update(['role' => $best]);
        }
    }
};
