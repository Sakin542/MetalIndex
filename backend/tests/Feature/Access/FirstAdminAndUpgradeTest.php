<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The first administrator, and accounts that existed before STEP 06. */
class FirstAdminAndUpgradeTest extends AccessTestCase
{
    public function test_a_verified_account_becomes_the_first_administrator(): void
    {
        $user = $this->user(attributes: ['email' => 'first@lab.org']);

        $this->artisan('metalindex:make-admin', ['email' => 'First@Lab.org'])->assertSuccessful();

        $this->assertSame(['admin'], $user->fresh()->roleSlugs()->all());
        $this->assertTrue($user->fresh()->hasPermission('roles.update'));
        $this->lastLog('role_changed');
    }

    public function test_the_command_refuses_unsuitable_accounts(): void
    {
        User::factory()->unverified()->create(['email' => 'unverified@lab.org']);
        User::factory()->suspended()->create(['email' => 'suspended@lab.org']);

        foreach (['unverified@lab.org', 'suspended@lab.org', 'nobody@lab.org'] as $email) {
            $this->artisan('metalindex:make-admin', ['email' => $email])->assertFailed();
        }
        $this->assertSame(0, User::query()->withRole(UserRole::Admin)->count());
    }

    public function test_a_second_administrator_needs_force(): void
    {
        $this->user(UserRole::Admin);
        $user = $this->user();

        $this->artisan('metalindex:make-admin', ['email' => $user->email])->assertFailed();
        $this->artisan('metalindex:make-admin', ['email' => $user->email, '--force' => true])->assertSuccessful();
        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_existing_users_keep_access_after_the_migration(): void
    {
        // The state STEP 05 left behind: old roles, several per user, old permissions.
        $make = fn (UserRole ...$roles) => User::factory()->withRoles(...$roles)->create();
        $super = $make(UserRole::SuperAdmin);
        $both = $make(UserRole::Viewer, UserRole::Researcher);
        $reviewer = $make(UserRole::Reviewer);
        $none = $make();
        $analyst = $make(UserRole::LabAnalyst);
        DB::table('permission_role')->delete();
        Role::query()->update(['permissions_initialized_at' => null]);

        (require database_path('migrations/2026_12_25_000006_give_every_user_exactly_one_platform_role.php'))->up();

        $roles = fn (User $u) => $u->fresh()->roleSlugs()->all();
        $this->assertSame([['admin'], ['researcher'], ['viewer'], ['viewer'], ['lab_analyst']], [$roles($super), $roles($both), $roles($reviewer), $roles($none), $roles($analyst)]);
        $this->assertSame(5, User::query()->where('status', 'active')->count());
        $this->assertTrue($super->fresh()->hasPermission('users.view'));
        $this->assertSame(Permission::count(), Role::findBySlug('admin')->permissions()->count());
        $this->assertSame(['roles' => ['super_admin']], DB::table('activity_logs')->where('subject_id', $super->id)->value('old_values') ? json_decode(DB::table('activity_logs')->where('subject_id', $super->id)->value('old_values'), true) : null);
        $this->assertSame(0, DB::table('activity_logs')->where('subject_id', $analyst->id)->count());

        $this->fromSpa()->actingAs($super->fresh())->getJson(self::API.'/users')->assertOk();
    }
}
