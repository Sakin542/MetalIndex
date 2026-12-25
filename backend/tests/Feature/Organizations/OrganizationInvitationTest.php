<?php

namespace Tests\Feature\Organizations;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Testing\TestResponse;

class OrganizationInvitationTest extends OrganizationTestCase
{
    private const EMAIL = 'new.person@lab.org';

    private function invite(string $email = self::EMAIL, array $extra = []): TestResponse
    {
        return $this->postJson($this->url('/invitations'), ['email' => $email, 'role' => 'member', ...$extra]);
    }

    private function join(string $token): TestResponse
    {
        return $this->postJson(self::API.'/auth/invitations/join', ['token' => $token]);
    }

    private function register(string $token, array $extra = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();

        return $this->fromSpa()->postJson(self::API.'/auth/invitations/accept', [
            'token' => $token, 'name' => 'New Person', 'organization' => 'Lab', 'country' => 'BD',
            'password' => 'V3ry-Str0ng-Pass!', 'password_confirmation' => 'V3ry-Str0ng-Pass!', ...$extra,
        ]);
    }

    public function test_a_new_person_gets_an_account_and_a_membership(): void
    {
        $department = $this->department();
        $this->as(OrganizationRole::Admin);
        $this->invite(extra: ['role' => 'admin', 'department_id' => $department->id])->assertCreated()->assertJsonPath('data.invitation.role_label', 'Organization Admin');
        $token = $this->token();

        $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token])->assertOk()
            ->assertJsonPath('data.organization', 'River Institute')->assertJsonPath('data.has_account', false)->assertJsonPath('data.role_label', 'Organization Admin');
        $this->register($token, ['role' => 'owner', 'organization_id' => 99])->assertCreated();

        $user = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame([UserRole::Viewer, $this->org->id], [$user->primaryRole(), $user->organization_id]);
        $member = $user->memberships()->sole();
        $this->assertSame([$this->org->id, OrganizationRole::Admin, $department->id], [$member->organization_id, $member->role, $member->department_id]);
        $this->register($token)->assertGone(); // works once
    }

    public function test_an_existing_account_joins_only_after_accepting_and_is_not_duplicated(): void
    {
        $user = $this->user(UserRole::Researcher, ['email' => self::EMAIL]);
        $this->actAs($this->owner);
        $this->invite(strtoupper(self::EMAIL))->assertCreated()->assertDontSee('has_account');
        $this->assertSame(0, $user->memberships()->count());
        $token = $this->token();
        $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token])->assertJsonPath('data.has_account', true);
        $this->register($token)->assertConflict();

        $this->actAs($user);
        $this->join($token)->assertOk()->assertJsonPath('data.organization_id', $this->org->id);
        $this->join($token)->assertGone();
        $this->assertSame([1, 1, UserRole::Researcher], [User::query()->where('email', self::EMAIL)->count(), $user->memberships()->count(), $user->fresh()->primaryRole()]);
        $this->assertSame($user->id, $this->lastLog('member_joined')->user_id);
    }

    public function test_another_account_cannot_use_the_link(): void
    {
        $this->actAs($this->owner);
        $this->invite()->assertCreated();
        $token = $this->token();
        $thief = $this->user();
        $this->actAs($thief);
        $this->join($token)->assertForbidden();
        $this->assertSame(0, $thief->memberships()->count());
        $this->assertSame('pending', UserInvitation::query()->sole()->status());
    }

    public function test_expired_cancelled_and_replaced_links_do_not_work(): void
    {
        $user = $this->user(attributes: ['email' => self::EMAIL]);
        $this->actAs($this->owner);
        $this->putJson($this->url('/settings'), ['invitation_expiry_days' => 2])->assertOk();
        $id = $this->invite()->json('data.invitation.id');
        $first = $this->token();
        $this->travel(2)->days();
        $this->travel(1)->minutes();
        $this->actAs($user);
        $this->join($first)->assertGone();

        $this->actAs($this->owner);
        $this->postJson($this->url("/invitations/{$id}/resend"))->assertOk();
        $second = $this->token();
        $this->actAs($user);
        $this->join($first)->assertGone();

        $this->actAs($this->owner);
        $this->postJson($this->url("/invitations/{$id}/cancel"))->assertOk();
        $this->actAs($user);
        $this->join($second)->assertGone();
        $this->assertSame(0, $user->memberships()->count());
    }

    public function test_a_link_dies_with_the_rights_of_its_sender_or_the_organization(): void
    {
        $user = $this->user(attributes: ['email' => self::EMAIL]);
        $admin = $this->as(OrganizationRole::Admin);
        $this->invite(extra: ['role' => 'admin'])->assertCreated();
        $token = $this->token();
        $lookup = fn () => $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token]);

        $admin->forceFill(['role' => OrganizationRole::Member])->save();
        $lookup()->assertGone();
        $admin->forceFill(['role' => OrganizationRole::Admin, 'status' => MembershipStatus::Removed])->save();
        $lookup()->assertGone();
        $admin->forceFill(['status' => MembershipStatus::Active])->save();
        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();
        $lookup()->assertGone();
        $this->org->forceFill(['status' => OrganizationStatus::Active])->save();
        $this->actAs($user);
        $this->join($token)->assertOk();
    }

    public function test_only_owner_and_admin_invite_and_nobody_above_their_role(): void
    {
        foreach ([OrganizationRole::DepartmentHead, OrganizationRole::Member] as $role) {
            $this->as($role);
            $this->invite()->assertForbidden();
            $this->getJson($this->url('/invitations'))->assertForbidden();
        }
        $this->as(OrganizationRole::Admin);
        $this->invite(extra: ['role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_duplicates_members_domains_and_other_organizations(): void
    {
        $member = $this->member();
        $this->actAs($this->owner);
        $this->invite($member->user->email)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->invite()->assertCreated();
        $this->invite()->assertUnprocessable();

        // The same person can be invited by another organization and by the platform at the same time.
        $other = Organization::factory()->create();
        $this->actAs($this->member(OrganizationRole::Owner, $other));
        $this->postJson($this->url('/invitations', $other), ['email' => self::EMAIL, 'role' => 'member'])->assertCreated();
        $this->platformAdmin();
        $this->postJson(self::API.'/invitations', ['email' => self::EMAIL, 'role' => 'viewer'])->assertCreated();
        // The platform list has only its own, and cannot cancel those of an organization.
        $this->getJson(self::API.'/invitations')->assertJsonPath('meta.total', 1);
        $foreign = $this->inOrganization($other, fn () => UserInvitation::query()->sole());
        $this->postJson(self::API."/invitations/{$foreign->id}/cancel")->assertNotFound();

        $this->actAs($this->owner);
        $this->putJson($this->url('/settings'), ['allowed_email_domains' => ['River.org']])->assertOk();
        $this->invite('a@evil-river.org')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->invite('a@river.org')->assertCreated();
    }

    public function test_someone_who_left_can_come_back_to_the_same_membership(): void
    {
        $member = $this->member(attributes: ['status' => MembershipStatus::Left, 'ended_at' => now()]);
        $this->actAs($this->owner);
        $this->invite($member->user->email)->assertCreated();
        $token = $this->token();
        $this->actAs($member);
        $this->join($token)->assertOk();
        $fresh = $member->fresh();
        $this->assertSame([MembershipStatus::Active, null], [$fresh->status, $fresh->ended_at]);
        $this->assertSame(1, OrganizationMember::query()->where('user_id', $member->user_id)->count());
    }

    public function test_the_default_role_is_used_and_department_heads_need_a_department(): void
    {
        $this->actAs($this->owner);
        $this->postJson($this->url('/invitations'), ['email' => 'a@b.org'])->assertCreated()->assertJsonPath('data.invitation.role', 'member');
        $this->invite('c@b.org', ['role' => 'department_head'])->assertUnprocessable()->assertJsonValidationErrors('department_id');

        $department = $this->department();
        $user = $this->user(attributes: ['email' => self::EMAIL]);
        $this->invite(extra: ['role' => 'department_head', 'department_id' => $department->id])->assertCreated();
        $token = $this->token();
        $this->actAs($user);
        $this->join($token)->assertOk();
        $this->assertSame($user->id, $department->fresh()->head_user_id);
    }

    public function test_invitations_per_hour_are_limited_for_the_whole_organization(): void
    {
        config(['metalindex.organizations.invitations_per_hour' => 3]);
        $this->actAs($this->owner);
        foreach ([1, 2, 3] as $i) {
            $this->invite("p{$i}@lab.org")->assertCreated();
        }
        $this->as(OrganizationRole::Admin);
        $this->invite('p4@lab.org')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(61)->minutes();
        $this->invite('p4@lab.org')->assertCreated();
    }

    public function test_tokens_are_never_logged_or_returned(): void
    {
        $this->actAs($this->owner);
        $response = $this->invite();
        $token = $this->token();
        $hash = UserInvitation::query()->sole()->token_hash;
        foreach ([$response->content(), $this->getJson($this->url('/invitations'))->content(), $this->getJson($this->url('/activity'))->content(), ActivityLog::query()->get()->toJson()] as $text) {
            $this->assertStringNotContainsString($token, $text);
            $this->assertStringNotContainsString($hash, $text);
        }
    }
}
