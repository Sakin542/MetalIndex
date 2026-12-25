<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;

/** List, edit, roles and statuses, including the Admin protection rules. */
class UserManagementTest extends AccessTestCase
{
    private function url(User $user, string $action = ''): string
    {
        return self::API."/users/{$user->id}".($action === '' ? '' : "/{$action}");
    }

    /** Lets project managers manage users, to test the rules beyond the permission. */
    private function delegateUserManagement(): void
    {
        Role::findBySlug('project_manager')->permissions()->syncWithoutDetaching(
            Permission::query()->where('slug', 'like', 'users.%')->pluck('id'),
        );
    }

    public function test_the_list_can_be_searched_filtered_and_sorted(): void
    {
        $this->signIn();
        $this->user(UserRole::Viewer, ['name' => 'Aisha Rahman', 'email' => 'aisha@lab.org']);
        $this->user(UserRole::Researcher, ['name' => 'Zoe Miller', 'status' => UserStatus::Suspended]);
        $this->user(UserRole::Viewer, ['name' => '100% Real']);

        $names = fn (string $query) => $this->getJson(self::API."/users?{$query}")->assertOk()->json('data.*.name');

        $this->assertSame(['Aisha Rahman'], $names('search=aisha@lab'));
        $this->assertNotContains('Aisha Rahman', $names('search='.urlencode('%'))); // not a wildcard
        $this->assertSame(['Zoe Miller'], $names('role=researcher'));
        $this->assertSame(['Zoe Miller'], $names('status=suspended'));
        $this->assertSame('Zoe Miller', $names('sort=name&direction=desc')[0]);
        $this->getJson(self::API.'/users?per_page=2')->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 4);
        $this->getJson(self::API.'/users?sort=password')->assertUnprocessable();
    }

    public function test_user_data_never_contains_secrets(): void
    {
        $this->signIn();
        $user = $this->user();

        $this->getJson($this->url($user))->assertOk()
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.remember_token')
            ->assertJsonPath('data.abilities.suspend', true);
    }

    public function test_an_administrator_edits_a_profile_but_not_role_status_or_email(): void
    {
        $this->signIn();
        $user = $this->user(attributes: ['email' => 'old@lab.org', 'department' => 'Chemistry']);

        $this->putJson($this->url($user), [
            'name' => 'Edited', 'organization' => 'Institute', 'country' => 'BD', 'department' => 'Soil',
            'email' => 'new@lab.org', 'status' => 'deactivated', 'role' => 'admin',
        ])->assertOk();

        $user->refresh();
        $this->assertSame(['Edited', 'old@lab.org', UserStatus::Active, UserRole::Viewer], [$user->name, $user->email, $user->status, $user->primaryRole()]);
        $this->assertSame('Chemistry', $this->lastLog('profile_updated')->old_values['department']);
    }

    public function test_changing_a_role_is_logged_with_old_new_and_reason(): void
    {
        $admin = $this->signIn();
        $user = $this->user();

        $this->putJson($this->url($user, 'role'), ['role' => 'researcher', 'reason' => 'Joined the field team'])->assertOk()
            ->assertJsonPath('data.role', 'researcher');

        $this->assertSame(['researcher'], $user->fresh()->roleSlugs()->all());
        $log = $this->lastLog('role_changed');
        $this->assertSame([$admin->id, ['role' => 'viewer'], ['role' => 'researcher'], 'Joined the field team', '127.0.0.1'],
            [$log->user_id, $log->old_values, $log->new_values, $log->reason, $log->ip_address]);
        $this->putJson($this->url($user, 'role'), ['role' => 'super_admin'])->assertUnprocessable();
    }

    public function test_giving_or_taking_the_admin_role_needs_the_password(): void
    {
        $this->signIn();
        $user = $this->user();

        $this->putJson($this->url($user, 'role'), ['role' => 'admin'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson($this->url($user, 'role'), ['role' => 'admin', 'current_password' => 'nope'])->assertUnprocessable();
        $this->putJson($this->url($user, 'role'), ['role' => 'admin', 'current_password' => self::PASSWORD])->assertOk();

        $this->putJson($this->url($user, 'role'), ['role' => 'viewer'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson($this->url($user, 'role'), ['role' => 'viewer', 'current_password' => self::PASSWORD])->assertOk();
    }

    public function test_administrators_cannot_act_on_themselves(): void
    {
        $admin = $this->signIn();
        $this->user(UserRole::Admin); // not the last one, so only the self rule can refuse

        $this->putJson($this->url($admin, 'role'), ['role' => 'viewer', 'current_password' => self::PASSWORD])->assertForbidden();
        $this->postJson($this->url($admin, 'suspend'), ['reason' => 'test'])->assertForbidden();
        $this->postJson($this->url($admin, 'deactivate'), ['reason' => 'test'])->assertForbidden();
        $this->assertTrue($admin->fresh()->isAdmin());
        $this->assertTrue($admin->fresh()->isActive());
    }

    public function test_the_last_active_administrator_is_protected(): void
    {
        $this->signIn();
        $last = auth()->user();
        // Neither of these can sign in and use the admin pages, so they do not count.
        $this->user(UserRole::Admin, ['status' => UserStatus::Suspended]);
        User::factory()->admin()->unverified()->create();

        // Acting admin -> their own rights were taken by someone else in the meantime
        // is covered by the concurrency check; here a second admin blocks the first.
        $second = $this->user(UserRole::Admin);
        $this->actingAs($second);
        $this->postJson($this->url($last, 'suspend'), ['reason' => 'Leave'])->assertOk();

        $access = app(\App\Services\Access\UserAccessService::class);
        $helper = $this->user(UserRole::Admin, ['email_verified_at' => null]);
        foreach ([
            fn () => $access->suspend($helper, $second, 'x'),
            fn () => $access->deactivate($helper, $second, 'x'),
            fn () => $access->changeRole($helper, $second, UserRole::Viewer),
        ] as $change) {
            try {
                $change();
                $this->fail('The last administrator was removed.');
            } catch (\App\Exceptions\ApiException $e) {
                $this->assertSame(409, $e->status());
            }
        }
        $this->assertTrue($second->fresh()->isActive() && $second->fresh()->isAdmin());
    }

    public function test_an_actor_who_lost_their_rights_meanwhile_is_refused(): void
    {
        $actor = $this->signIn();
        $target = $this->user(UserRole::Admin);
        $actor->roles; // loaded before the change, like a request that waits for the lock
        User::query()->find($actor->id)->setRole(UserRole::Viewer);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(\App\Services\Access\UserAccessService::class)->changeRole($actor, $target, UserRole::Viewer);
    }

    public function test_only_administrators_manage_or_appoint_administrators(): void
    {
        $this->delegateUserManagement();
        $admin = $this->user(UserRole::Admin);
        $viewer = $this->user();
        $this->signIn(UserRole::ProjectManager);

        $this->postJson($this->url($admin, 'suspend'), ['reason' => 'test'])->assertForbidden();
        $this->postJson($this->url($admin, 'force-logout'))->assertForbidden();
        $this->postJson($this->url($admin, 'password-reset'))->assertForbidden();
        $this->putJson($this->url($admin, 'role'), ['role' => 'viewer', 'current_password' => self::PASSWORD])->assertForbidden();
        $this->putJson($this->url($viewer, 'role'), ['role' => 'admin', 'current_password' => self::PASSWORD])->assertForbidden();
        $this->postJson(self::API.'/invitations', ['email' => 'a@b.org', 'role' => 'admin', 'current_password' => self::PASSWORD])->assertForbidden();
        // What was delegated does work.
        $this->postJson($this->url($viewer, 'suspend'), ['reason' => 'test'])->assertOk();
    }

    public function test_suspending_revokes_sessions_remember_tokens_and_reset_links(): void
    {
        $this->signIn();
        $user = $this->user(attributes: ['remember_token' => 'old-token']);
        $this->sessionFor($user);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'hash', 'created_at' => now()]);

        $this->postJson($this->url($user, 'suspend'), ['reason' => 'Left the lab'])->assertOk()->assertJsonPath('data.status', 'suspended');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
        $this->assertSame('Left the lab', $this->lastLog('suspended')->reason);
    }

    public function test_a_reason_and_a_future_date_are_required(): void
    {
        $this->signIn();
        $user = $this->user();

        $this->postJson($this->url($user, 'suspend'))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->url($user, 'deactivate'))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->url($user, 'suspend'), ['reason' => 'test', 'suspended_until' => now()->subDay()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('suspended_until');
    }

    public function test_a_blocked_user_learns_the_status_only_after_the_correct_password(): void
    {
        $user = $this->user(attributes: ['status' => UserStatus::Deactivated]);

        $this->fromSpa()->postJson(self::API.'/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable()->assertDontSee('deactivated');
        $this->postJson(self::API.'/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertForbidden()->assertSee('deactivated');
    }

    public function test_the_status_is_checked_on_every_request(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $this->getJson(self::API.'/auth/me')->assertOk();

        User::query()->whereKey($user->id)->update(['status' => 'suspended']);
        $this->actingAs($user->fresh());

        $this->getJson(self::API.'/auth/me')->assertUnauthorized()->assertSee('suspended');
    }

    public function test_a_suspension_ends_at_its_date(): void
    {
        $this->signIn();
        $user = $this->user();
        // A client in another timezone: the moment counts, not the wall-clock time.
        $until = now()->addDays(2)->setTimezone('Asia/Dhaka');
        $this->postJson($this->url($user, 'suspend'), ['reason' => 'Two days', 'suspended_until' => $until->toIso8601String()])->assertOk();
        $this->assertSame($until->getTimestamp(), $user->fresh()->suspended_until->getTimestamp());

        $login = fn () => $this->postJson(self::API.'/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        $this->travel(47)->hours();
        $login()->assertForbidden();
        $this->travel(2)->hours();
        $login()->assertOk();

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
        $this->assertNull($this->lastLog('suspension_ended')->user_id);
    }

    public function test_the_scheduler_ends_suspensions_too(): void
    {
        $due = $this->user(attributes: ['status' => UserStatus::Suspended, 'suspended_until' => now()->subMinute()]);
        $open = $this->user(attributes: ['status' => UserStatus::Suspended]);

        $this->artisan('metalindex:lift-suspensions')->assertSuccessful();

        $this->assertSame(UserStatus::Active, $due->fresh()->status);
        $this->assertSame(UserStatus::Suspended, $open->fresh()->status);
    }

    public function test_deactivating_keeps_the_data_and_can_be_undone(): void
    {
        $this->signIn();
        $user = $this->user(UserRole::Researcher);

        $this->postJson($this->url($user, 'deactivate'), ['reason' => 'Contract ended'])->assertOk();
        $this->postJson($this->url($user, 'deactivate'), ['reason' => 'Again'])->assertConflict();
        $this->assertNotNull(User::query()->find($user->id));

        $this->postJson($this->url($user, 'activate'))->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.status_reason', null)->assertJsonPath('data.role', 'researcher');
        $this->postJson($this->url($user, 'activate'))->assertConflict();
    }

    public function test_force_logout_ends_every_session(): void
    {
        $this->signIn();
        $user = $this->user();
        $this->sessionFor($user);
        $this->sessionFor($user);

        $this->postJson($this->url($user, 'force-logout'))->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(UserStatus::Active, $user->fresh()->status);
        $this->lastLog('forced_logout');
    }

    public function test_an_administrator_sends_a_password_reset_link(): void
    {
        $this->signIn();
        $user = $this->user();

        $this->postJson($this->url($user, 'password-reset'))->assertOk();

        \Illuminate\Support\Facades\Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->lastLog('password_reset_sent');
        $blocked = $this->user(attributes: ['status' => UserStatus::Suspended]);
        $this->postJson($this->url($blocked, 'password-reset'))->assertConflict();
    }

    public function test_loading_photos_does_not_use_up_the_api_limit(): void
    {
        config(['metalindex.api.rate_limit' => 3]);
        $admin = $this->signIn();

        foreach (range(1, 6) as $i) {
            $this->getJson(self::API."/users/{$admin->id}/photo")->assertNotFound();
        }
        $this->getJson(self::API.'/users')->assertOk();
    }
}
