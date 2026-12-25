<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\RoleRequest;
use App\Models\User;

class RoleRequestTest extends AccessTestCase
{
    private const URL = self::API.'/auth/role-requests';

    private const REASON = 'I join the river sampling team.';

    private function request(User $user, string $role = 'researcher'): RoleRequest
    {
        $this->fromSpa()->actingAs($user)->postJson(self::URL, ['role' => $role, 'reason' => self::REASON])->assertCreated();

        return RoleRequest::query()->latest('id')->first();
    }

    public function test_an_approved_request_changes_the_role(): void
    {
        $viewer = $this->user();
        $request = $this->request($viewer);
        $admin = $this->signIn();

        $this->getJson(self::API.'/role-requests?status=pending')->assertOk()->assertJsonPath('data.0.user.id', $viewer->id);
        $this->postJson(self::API."/role-requests/{$request->id}/approve", ['note' => 'Welcome'])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame(UserRole::Researcher, $viewer->fresh()->primaryRole());
        $this->assertSame($admin->id, $this->lastLog('role_changed')->user_id);
        $this->assertSame('Welcome', $this->lastLog('role_request_approved')->reason);
        $this->postJson(self::API."/role-requests/{$request->id}/reject", ['note' => 'Too late'])->assertConflict();
    }

    public function test_a_request_waits_until_the_email_address_is_verified(): void
    {
        $viewer = $this->user();
        $request = $this->request($viewer);
        $viewer->forceFill(['email_verified_at' => null])->save();
        $this->signIn();

        $this->getJson(self::API.'/role-requests')->assertJsonPath('data.0.user.email_verified', false);
        $this->postJson(self::API."/role-requests/{$request->id}/approve")->assertConflict();
        $this->assertSame(UserRole::Viewer, $viewer->fresh()->primaryRole());

        $viewer->forceFill(['email_verified_at' => now()])->save();
        $this->postJson(self::API."/role-requests/{$request->id}/approve")->assertOk();
    }

    public function test_a_rejection_needs_a_note_the_user_can_read(): void
    {
        $viewer = $this->user();
        $request = $this->request($viewer);
        $this->signIn();

        $this->postJson(self::API."/role-requests/{$request->id}/reject")->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson(self::API."/role-requests/{$request->id}/reject", ['note' => 'Ask your supervisor first'])->assertOk();

        $this->assertSame(UserRole::Viewer, $viewer->fresh()->primaryRole());
        $this->actingAs($viewer)->getJson(self::URL)->assertJsonPath('data.requests.0.review_note', 'Ask your supervisor first');
        $this->request($viewer); // a new one is possible now
    }

    public function test_one_open_request_per_user(): void
    {
        $viewer = $this->user();
        $this->request($viewer);

        $this->postJson(self::URL, ['role' => 'lab_analyst', 'reason' => self::REASON])->assertConflict();
    }

    public function test_nobody_can_request_admin_or_a_lower_role(): void
    {
        $this->signIn(UserRole::Researcher);

        foreach (['admin', 'super_admin', 'viewer', 'researcher', 'lab_analyst'] as $i => $role) {
            $this->travel($i)->hours();
            $this->postJson(self::URL, ['role' => $role, 'reason' => self::REASON])->assertUnprocessable();
        }
        $this->getJson(self::URL)->assertJsonPath('data.requestable_roles.*.value', ['project_manager']);
    }

    public function test_a_request_that_no_longer_applies_cannot_be_approved(): void
    {
        $promoted = $this->user();
        $blocked = $this->user();
        $first = $this->request($promoted);
        $second = $this->request($blocked);
        $promoted->setRole(UserRole::Admin);
        $blocked->forceFill(['status' => UserStatus::Suspended])->save();
        $this->signIn();

        $this->postJson(self::API."/role-requests/{$first->id}/approve")->assertConflict();
        $this->postJson(self::API."/role-requests/{$second->id}/approve")->assertConflict();
        $this->assertTrue($promoted->fresh()->isAdmin());
    }

    public function test_role_requests_are_rate_limited(): void
    {
        $this->signIn(UserRole::Viewer);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, [])->assertUnprocessable();
        }
        $this->postJson(self::URL, [])->assertTooManyRequests();
    }
}
