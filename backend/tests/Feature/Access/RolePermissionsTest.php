<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\PermissionCatalogue;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

/** Who may do what, and how an administrator changes it. */
class RolePermissionsTest extends AccessTestCase
{
    /** Every administrative endpoint, as [method, path]. {u} is another user. */
    private const ADMIN_ENDPOINTS = [
        ['GET', '/users'], ['GET', '/users/summary'], ['GET', '/users/export'], ['GET', '/users/{u}'],
        ['PUT', '/users/{u}'], ['PUT', '/users/{u}/role'], ['POST', '/users/{u}/activate'],
        ['POST', '/users/{u}/suspend'], ['POST', '/users/{u}/deactivate'], ['POST', '/users/{u}/force-logout'],
        ['POST', '/users/{u}/password-reset'], ['GET', '/invitations'], ['POST', '/invitations'],
        ['GET', '/role-requests'], ['GET', '/roles'], ['PUT', '/roles/viewer/permissions'], ['POST', '/roles/viewer/reset'],
        ['GET', '/activity-logs'], ['GET', '/activity-logs/actions'], ['GET', '/activity-logs/export'], ['GET', '/login-history'],
        ['POST', '/metals'],
    ];

    /** @return array<string, array{UserRole}> */
    public static function rolesWithoutAdministration(): array
    {
        return [
            'project manager' => [UserRole::ProjectManager],
            'researcher' => [UserRole::Researcher],
            'laboratory analyst' => [UserRole::LabAnalyst],
            'viewer' => [UserRole::Viewer],
        ];
    }

    #[DataProvider('rolesWithoutAdministration')]
    public function test_only_administrators_reach_administration(UserRole $role): void
    {
        config(['metalindex.api.rate_limit' => 1000]);
        $other = $this->user();
        $this->signIn($role);

        foreach (self::ADMIN_ENDPOINTS as [$method, $path]) {
            $response = $this->json($method, self::API.str_replace('{u}', (string) $other->id, $path));
            $this->assertSame(403, $response->status(), "{$role->value} got {$response->status()} for {$method} {$path}");
        }
    }

    public function test_guests_get_401_everywhere(): void
    {
        config(['metalindex.api.rate_limit' => 1000]);
        $other = $this->user();

        foreach ([...self::ADMIN_ENDPOINTS, ['GET', '/auth/access'], ['GET', '/auth/devices'], ['POST', '/auth/role-requests'], ['GET', "/users/{$other->id}/photo"]] as [$method, $path]) {
            $this->json($method, self::API.str_replace('{u}', (string) $other->id, $path))->assertUnauthorized();
        }
    }

    public function test_an_administrator_reaches_every_list(): void
    {
        $this->signIn();

        foreach (['/users', '/users/summary', '/users/export', '/invitations', '/role-requests', '/roles', '/activity-logs', '/activity-logs/actions', '/activity-logs/export', '/login-history'] as $path) {
            $this->getJson(self::API.$path)->assertOk();
        }
    }

    public function test_an_unverified_administrator_cannot_use_administration(): void
    {
        $this->fromSpa()->actingAs(User::factory()->admin()->unverified()->create());

        $this->getJson(self::API.'/roles')->assertForbidden();
    }

    #[DataProvider('rolesWithoutAdministration')]
    public function test_every_role_can_use_its_own_account_pages(UserRole $role): void
    {
        $user = $this->signIn($role);

        $this->getJson(self::API.'/auth/me')->assertOk()
            ->assertJsonPath('data.user.role', $role->value)
            ->assertJsonPath('data.user.permissions', collect(PermissionCatalogue::defaultsFor($role))->sort()->values()->all());
        $this->getJson(self::API.'/auth/access')->assertOk();
        $this->getJson(self::API.'/auth/login-history')->assertOk();
        $this->getJson(self::API.'/auth/role-requests')->assertOk();
        $this->putJson(self::API.'/auth/profile', ['name' => 'New Name', 'organization' => 'Lab', 'country' => 'BD'])->assertOk();
        $this->assertSame('New Name', $user->refresh()->name);
    }

    public function test_role_defaults_follow_the_specification(): void
    {
        $can = fn (UserRole $role, string $permission) => in_array($permission, PermissionCatalogue::defaultsFor($role), true);

        $this->assertTrue($can(UserRole::ProjectManager, 'ai.agents.approve'));
        $this->assertFalse($can(UserRole::ProjectManager, 'users.view'));
        $this->assertTrue($can(UserRole::Researcher, 'ai.predictions.run'));
        $this->assertFalse($can(UserRole::Researcher, 'measurements.approve'));
        $this->assertTrue($can(UserRole::LabAnalyst, 'measurements.sign_off'));
        $this->assertFalse($can(UserRole::LabAnalyst, 'indices.calculate'));
        $this->assertTrue($can(UserRole::Viewer, 'role_requests.create'));
        $this->assertFalse($can(UserRole::Viewer, 'unapproved_data.view'));

        // No typing mistakes: every default exists in the catalogue.
        foreach (UserRole::assignable() as $role) {
            $defaults = PermissionCatalogue::defaultsFor($role);
            $this->assertSame([], array_diff($defaults, PermissionCatalogue::slugs()));
            $this->assertSame($defaults, array_values(array_unique($defaults)));
        }
    }

    public function test_a_permission_change_applies_to_the_next_request(): void
    {
        $viewer = $this->user();
        $this->signIn();
        $permissions = [...PermissionCatalogue::defaultsFor(UserRole::Viewer), 'roles.view'];

        $this->putJson(self::API.'/roles/viewer/permissions', ['permissions' => $permissions, 'current_password' => self::PASSWORD, 'reason' => 'Pilot'])
            ->assertOk()->assertJsonPath('data.is_default', false);

        $log = $this->lastLog('permissions_updated');
        $this->assertSame(['added' => ['roles.view']], $log->new_values);
        $this->assertSame('Pilot', $log->reason);

        $admin = Auth::user();
        $this->actingAs($viewer)->getJson(self::API.'/roles')->assertOk();

        $this->actingAs($admin)->postJson(self::API.'/roles/viewer/reset', ['current_password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.is_default', true);
        $this->actingAs($viewer)->getJson(self::API.'/users')->assertForbidden();
        $this->lastLog('permissions_reset');
    }

    public function test_editing_permissions_needs_the_current_password(): void
    {
        $this->signIn();

        foreach ([[], ['current_password' => 'wrong']] as $password) {
            $this->putJson(self::API.'/roles/viewer/permissions', ['permissions' => [], ...$password])
                ->assertUnprocessable()->assertJsonValidationErrors('current_password');
            $this->postJson(self::API.'/roles/viewer/reset', $password)
                ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        }
        $this->assertNotEmpty(Role::findBySlug('viewer')->permissions);
    }

    public function test_the_admin_role_cannot_lose_user_and_role_management(): void
    {
        $this->signIn();

        foreach (PermissionCatalogue::ADMIN_LOCKED as $slug) {
            $this->travel(1)->minutes(); // stay below the rate limit
            $this->putJson(self::API.'/roles/admin/permissions', [
                'permissions' => array_values(array_diff(PermissionCatalogue::slugs(), [$slug])), 'current_password' => self::PASSWORD,
            ])->assertUnprocessable()->assertJsonValidationErrors('permissions');
        }

        $this->putJson(self::API.'/roles/admin/permissions', [
            'permissions' => PermissionCatalogue::ADMIN_LOCKED, 'current_password' => self::PASSWORD,
        ])->assertOk();
    }

    public function test_no_other_role_can_get_the_right_to_edit_permissions(): void
    {
        $this->signIn();

        $this->putJson(self::API.'/roles/viewer/permissions', ['permissions' => ['roles.update'], 'current_password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions');
    }

    public function test_lists_of_people_from_every_organization_stay_with_the_admin_role(): void
    {
        $this->signIn();

        foreach (['users.view', 'users.export', 'users.invite', 'activity_logs.view', 'activity_logs.export', 'login_history.view', 'role_requests.review'] as $slug) {
            $this->travel(1)->minutes(); // stay below the rate limit
            $this->putJson(self::API.'/roles/project_manager/permissions', ['permissions' => [$slug], 'current_password' => self::PASSWORD])
                ->assertUnprocessable()->assertJsonValidationErrors('permissions');
        }
        foreach (UserRole::assignable() as $role) {
            if ($role !== UserRole::Admin) {
                $this->assertSame([], array_intersect(PermissionCatalogue::defaultsFor($role), PermissionCatalogue::ADMIN_ONLY));
            }
        }
    }

    public function test_unknown_permissions_and_retired_roles_are_refused(): void
    {
        $this->signIn();

        $this->putJson(self::API.'/roles/viewer/permissions', ['permissions' => ['users.fly'], 'current_password' => self::PASSWORD])->assertUnprocessable();
        $this->putJson(self::API.'/roles/super_admin/permissions', ['permissions' => [], 'current_password' => self::PASSWORD])->assertNotFound();
    }

    public function test_the_matrix_labels_what_exists_now(): void
    {
        $this->signIn();
        $groups = collect($this->getJson(self::API.'/roles')->assertOk()->assertJsonCount(5, 'data.roles')->json('data.groups'));
        $permissions = $groups->flatMap(fn ($g) => $g['permissions'])->keyBy('slug');

        $this->assertCount(count(PermissionCatalogue::slugs()), $permissions);
        $this->assertTrue($permissions['users.view']['is_available']);
        $this->assertFalse($permissions['ai.agents.run']['is_available']);
        $this->assertSame(70, $permissions['ai.agents.run']['available_in_step']);
        $this->assertNotEmpty($permissions['ai.agents.run']['description']);
    }

    public function test_running_the_seeder_again_keeps_the_changes_of_administrators(): void
    {
        $viewer = Role::findBySlug('viewer');
        $viewer->permissions()->sync(Permission::query()->whereIn('slug', ['roles.view'])->pluck('id'));

        $this->seed(PermissionSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->assertSame(['roles.view'], $viewer->permissions()->pluck('slug')->all());
    }

    public function test_the_seeder_gives_new_permissions_to_their_default_roles_only(): void
    {
        $viewer = Role::findBySlug('viewer');
        $viewer->permissions()->sync([]);
        Permission::query()->where('slug', 'gis.view')->delete(); // as if the catalogue had just gained it

        $this->seed(PermissionSeeder::class);

        $this->assertSame(['gis.view'], $viewer->permissions()->pluck('slug')->all());
    }

    public function test_saving_without_a_change_logs_nothing(): void
    {
        $this->signIn();
        $this->postJson(self::API.'/roles/viewer/reset', ['current_password' => self::PASSWORD])->assertOk();

        $this->assertSame(0, ActivityLog::query()->where('module', 'roles')->count());
    }

    public function test_saving_an_outdated_matrix_does_not_undo_another_administrators_change(): void
    {
        $this->signIn();
        $loaded = Role::query()->where('slug', 'viewer')->sole()->permissions()->pluck('slug')->all();
        $save = fn (array $permissions) => $this->putJson(self::API.'/roles/viewer/permissions', [
            'permissions' => $permissions, 'loaded_permissions' => $loaded, 'current_password' => self::PASSWORD,
        ]);

        $save(array_values(array_diff($loaded, ['reports.view'])))->assertOk();
        $save([...$loaded, 'roles.view'])->assertConflict();

        $now = Role::query()->where('slug', 'viewer')->sole()->permissions()->pluck('slug')->all();
        $this->assertNotContains('reports.view', $now);
        $this->assertNotContains('roles.view', $now);
    }
}
