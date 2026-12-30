<?php

namespace Tests\Feature\Organizations;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\UserStatus;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class MemberTest extends OrganizationTestCase
{
    /** @return array<string, array{OrganizationRole, bool}> */
    public static function managers(): array
    {
        return [
            'owner' => [OrganizationRole::Owner, true],
            'admin' => [OrganizationRole::Admin, true],
            'department head' => [OrganizationRole::DepartmentHead, false],
            'member' => [OrganizationRole::Member, false],
        ];
    }

    #[DataProvider('managers')]
    public function test_who_may_change_members(OrganizationRole $role, bool $allowed): void
    {
        $target = $this->member();
        $department = $this->department();
        $this->as($role);
        $status = $allowed ? 200 : 403;

        $this->putJson($this->url("/members/{$target->id}/role"), ['role' => 'admin'])->assertStatus($status);
        $this->putJson($this->url("/members/{$target->id}/department"), ['department_id' => $department->id])->assertStatus($status);
        $this->postJson($this->url("/members/{$target->id}/suspend"))->assertStatus($status);
        $this->postJson($this->url("/members/{$target->id}/reactivate"))->assertStatus($status);
        $this->deleteJson($this->url("/members/{$target->id}"))->assertStatus($status);
        $this->assertSame($allowed ? MembershipStatus::Removed : MembershipStatus::Active, $target->fresh()->status);
    }

    public function test_an_admin_cannot_touch_an_owner_or_create_one(): void
    {
        $this->member(OrganizationRole::Owner);
        $target = $this->member();
        $me = $this->as(OrganizationRole::Admin);

        $this->putJson($this->url("/members/{$this->owner->id}/role"), ['role' => 'member'])->assertForbidden();
        $this->putJson($this->url("/members/{$this->owner->id}/department"), ['department_id' => null])->assertForbidden();
        $this->postJson($this->url("/members/{$this->owner->id}/suspend"))->assertForbidden();
        $this->deleteJson($this->url("/members/{$this->owner->id}"))->assertForbidden();
        $this->putJson($this->url("/members/{$target->id}/role"), ['role' => 'owner', 'current_password' => self::PASSWORD])->assertForbidden();
        $this->putJson($this->url("/members/{$me->id}/role"), ['role' => 'owner', 'current_password' => self::PASSWORD])->assertForbidden();
        $this->postJson($this->url('/transfer-ownership'), ['member_id' => $me->id, 'current_password' => self::PASSWORD])->assertForbidden();
        $this->assertSame(OrganizationRole::Owner, $this->owner->fresh()->role);
    }

    public function test_nobody_changes_their_own_role(): void
    {
        foreach ([OrganizationRole::Member, OrganizationRole::DepartmentHead, OrganizationRole::Admin, OrganizationRole::Owner] as $role) {
            $me = $this->as($role);
            $this->putJson($this->url("/members/{$me->id}/role"), ['role' => 'admin'])->assertForbidden();
            $this->assertSame($role, $me->fresh()->role);
        }
    }

    public function test_an_owner_appoints_a_second_owner_with_the_password(): void
    {
        $target = $this->member();
        $this->actAs($this->owner);
        $this->putJson($this->url("/members/{$target->id}/role"), ['role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson($this->url("/members/{$target->id}/role"), ['role' => 'owner', 'current_password' => self::PASSWORD])->assertOk();

        // Two Owners: one may now go, the last one may not.
        $this->deleteJson($this->url("/members/{$target->id}"))->assertOk();
        $this->postJson($this->url('/leave'))->assertConflict();
        $this->assertSame(MembershipStatus::Active, $this->owner->fresh()->status);
    }

    public function test_a_blocked_account_does_not_count_as_the_remaining_owner(): void
    {
        $blocked = $this->member(OrganizationRole::Owner);
        $blocked->user->forceFill(['status' => UserStatus::Suspended])->save();
        $this->actAs($this->owner);
        $this->postJson($this->url('/leave'))->assertConflict();
        // Removing the blocked one is fine: an active Owner remains.
        $this->deleteJson($this->url("/members/{$blocked->id}"))->assertOk();
    }

    public function test_ownership_transfer(): void
    {
        $target = $this->member();
        $suspended = $this->member(attributes: ['status' => MembershipStatus::Suspended]);
        $this->actAs($this->owner);
        $transfer = fn (int $id, string $password = self::PASSWORD) => $this->postJson($this->url('/transfer-ownership'), ['member_id' => $id, 'current_password' => $password]);

        $transfer($target->id, 'wrong')->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $transfer($suspended->id)->assertUnprocessable()->assertJsonValidationErrors('member_id');
        $transfer($this->owner->id)->assertUnprocessable();
        $transfer($target->id)->assertOk();

        $this->assertSame([OrganizationRole::Owner, OrganizationRole::Admin], [$target->fresh()->role, $this->owner->fresh()->role]);
        $log = $this->lastLog('ownership_transferred');
        $this->assertSame([$this->org->id, $this->owner->user->name, $target->user->name], [$log->organization_id, $log->old_values['owner'], $log->new_values['owner']]);
        $transfer($target->id)->assertForbidden();
    }

    public function test_leaving_ends_access_and_keeps_history(): void
    {
        $member = $this->member();
        $member->user->forceFill(['organization_id' => $this->org->id])->save();
        $team = $this->team($this->owner);
        $team->members()->attach($member->id);
        $this->actAs($member);

        $this->postJson($this->url('/leave'))->assertOk();
        $this->getJson($this->url())->assertNotFound();
        $fresh = $member->fresh();
        $this->assertSame([MembershipStatus::Left, 0, null], [$fresh->status, $fresh->teams()->count(), $fresh->user->organization_id]);
        $this->assertNotNull($fresh->ended_at);
        $this->assertSame([$team->name], $this->lastLog('member_left')->old_values['teams']);
        $this->assertNotNull(User::query()->find($member->user_id));
    }

    public function test_the_member_list_searches_filters_and_pages(): void
    {
        $department = $this->department();
        $anna = $this->member(OrganizationRole::Admin, attributes: ['department_id' => $department->id]);
        $anna->user->forceFill(['name' => 'Qxanna Khan', 'email' => 'anna@river.org'])->save();
        $left = $this->member(attributes: ['status' => MembershipStatus::Left]);
        $team = $this->team($anna);
        $this->actAs($this->owner);
        $ids = fn (string $query) => array_column($this->getJson($this->url("/members?{$query}"))->assertOk()->json('data'), 'id');

        $this->assertSame([$anna->id], $ids('search=qxanna'));
        $this->assertSame([$anna->id], $ids('search=river.org'));
        $this->assertSame([], $ids('search=%25'));
        $this->assertSame([$anna->id], $ids('role=admin'));
        $this->assertSame([$anna->id], $ids("department={$department->id}"));
        $this->assertSame([$anna->id], $ids("team={$team->id}"));
        $this->assertSame([$left->id], $ids('status=left'));
        $this->assertEqualsCanonicalizing([$this->owner->id, $anna->id], $ids(''));
        $this->getJson($this->url('/members?per_page=1'))->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->getJson($this->url('/members?role=boss'))->assertUnprocessable();
    }

    public function test_a_plain_member_sees_names_but_no_email_addresses_or_former_members(): void
    {
        $this->owner->user->forceFill(['email' => 'secret@river.org', 'name' => "Orla O'Connell"])->save();
        $left = $this->member(attributes: ['status' => MembershipStatus::Left]);
        $me = $this->as(OrganizationRole::Member);

        $this->getJson($this->url('/members'))->assertOk()->assertJsonFragment(['name' => "Orla O'Connell"])
            ->assertDontSee('secret@river.org')->assertDontSee($left->user->email);
        // Neither can the address be guessed through the search.
        $this->getJson($this->url('/members?search=secret@river'))->assertJsonPath('meta.total', 0);
        $this->getJson($this->url('/members?status=left'))->assertForbidden();
        $this->getJson($this->url("/members?search={$me->user->name}"))->assertOk();
    }

    public function test_a_leader_must_hand_over_the_team_first(): void
    {
        $leader = $this->member();
        $this->team($leader, ['name' => 'Sediment']);
        $this->actAs($this->owner);

        $this->deleteJson($this->url("/members/{$leader->id}"))->assertConflict()->assertSee('Sediment');
        $this->postJson($this->url("/members/{$leader->id}/suspend"))->assertConflict();
        $this->actAs($leader);
        $this->postJson($this->url('/leave'))->assertConflict();
    }

    public function test_a_member_cannot_be_moved_to_an_archived_or_foreign_department(): void
    {
        $target = $this->member();
        $archived = $this->department(['status' => 'archived']);
        $foreign = $this->department(['organization_id' => \App\Models\Organization::factory()->create()->id]);
        $this->actAs($this->owner);

        foreach ([$archived, $foreign] as $department) {
            $this->putJson($this->url("/members/{$target->id}/department"), ['department_id' => $department->id])
                ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        }
    }

    public function test_former_members_cannot_be_changed(): void
    {
        $left = $this->member(attributes: ['status' => MembershipStatus::Left]);
        $this->actAs($this->owner);
        $this->postJson($this->url("/members/{$left->id}/reactivate"))->assertConflict();
        $this->putJson($this->url("/members/{$left->id}/role"), ['role' => 'admin'])->assertConflict();
        $this->deleteJson($this->url("/members/{$left->id}"))->assertConflict();
    }
}
