<?php

namespace Tests\Feature\Organizations;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Team;
use PHPUnit\Framework\Attributes\DataProvider;

class DepartmentAndTeamTest extends OrganizationTestCase
{
    #[DataProvider('managers')]
    public function test_who_may_manage_departments_and_teams(OrganizationRole $role, bool $allowed): void
    {
        $department = $this->department();
        $team = $this->team($this->owner);
        $this->as($role);
        $may = $allowed ? 200 : 403;

        $this->postJson($this->url('/departments'), ['name' => 'Water', 'code' => 'WAT'])->assertStatus($allowed ? 201 : 403);
        $this->putJson($this->url("/departments/{$department->id}"), ['name' => 'Water 2', 'code' => 'W2'])->assertStatus($may);
        $this->postJson($this->url("/departments/{$department->id}/archive"))->assertStatus($may);
        $this->postJson($this->url("/departments/{$department->id}/restore"))->assertStatus($may);
        $this->postJson($this->url('/teams'), ['name' => 'T', 'leader_member_id' => $this->owner->id])->assertStatus($allowed ? 201 : 403);
        $this->putJson($this->url("/teams/{$team->id}"), ['name' => 'T2'])->assertStatus($may);
        $this->postJson($this->url("/teams/{$team->id}/archive"))->assertStatus($may);
        $this->postJson($this->url("/teams/{$team->id}/restore"))->assertStatus($may);
        // Everybody in the organization can look.
        foreach (['/departments', "/departments/{$department->id}", '/teams', "/teams/{$team->id}", "/teams/{$team->id}/members"] as $path) {
            $this->getJson($this->url($path))->assertOk();
        }
    }

    public static function managers(): array
    {
        return MemberTest::managers();
    }

    public function test_department_codes_are_unique_inside_one_organization_only(): void
    {
        $this->department(['code' => 'WAT', 'organization_id' => Organization::factory()->create()->id]);
        $this->actAs($this->owner);
        $create = fn () => $this->postJson($this->url('/departments'), ['name' => 'Water', 'code' => ' wat ']);
        $create()->assertCreated()->assertJsonPath('data.department.code', 'WAT');
        $create()->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_the_head_gets_and_loses_the_department_head_role(): void
    {
        $first = $this->member();
        $second = $this->member();
        $suspended = $this->member(attributes: ['status' => MembershipStatus::Suspended]);
        $this->actAs($this->owner);
        $id = $this->postJson($this->url('/departments'), ['name' => 'Water', 'code' => 'WAT', 'head_member_id' => $first->id])
            ->assertCreated()->assertJsonPath('data.department.head.member_id', $first->id)->json('data.department.id');
        $this->assertSame([OrganizationRole::DepartmentHead, $id], [$first->fresh()->role, $first->fresh()->department_id]);

        $put = fn (?int $head) => $this->putJson($this->url("/departments/{$id}"), ['name' => 'Water', 'code' => 'WAT', 'head_member_id' => $head]);
        $put($suspended->id)->assertUnprocessable()->assertJsonValidationErrors('head_member_id');
        $put($second->id)->assertOk();
        $this->assertSame([OrganizationRole::Member, OrganizationRole::DepartmentHead], [$first->fresh()->role, $second->fresh()->role]);

        // A head who is suspended or leaves is no head any more; an Admin keeps the higher role.
        $this->postJson($this->url("/members/{$second->id}/suspend"))->assertOk();
        $this->assertNull(Department::query()->findOrFail($id)->head_user_id);
        $admin = $this->member(OrganizationRole::Admin);
        $put($admin->id)->assertOk();
        $this->assertSame(OrganizationRole::Admin, $admin->fresh()->role);
    }

    public function test_making_someone_department_head_by_role_needs_a_department(): void
    {
        $member = $this->member();
        $this->actAs($this->owner);
        $promote = fn () => $this->putJson($this->url("/members/{$member->id}/role"), ['role' => 'department_head']);
        $promote()->assertUnprocessable()->assertJsonValidationErrors('role');
        $department = $this->department();
        $member->forceFill(['department_id' => $department->id])->save();
        $promote()->assertOk();
        $this->assertSame($member->user_id, $department->fresh()->head_user_id);
        $this->putJson($this->url("/members/{$member->id}/role"), ['role' => 'member'])->assertOk();
        $this->assertNull($department->fresh()->head_user_id);
    }

    public function test_a_department_in_use_cannot_be_archived(): void
    {
        $department = $this->department();
        $member = $this->member(attributes: ['department_id' => $department->id]);
        $team = $this->team($this->owner, ['department_id' => $department->id]);
        $this->actAs($this->owner);
        $archive = fn () => $this->postJson($this->url("/departments/{$department->id}/archive"));

        $archive()->assertConflict();
        $this->putJson($this->url("/members/{$member->id}/department"), ['department_id' => null])->assertOk();
        $archive()->assertConflict();
        $this->putJson($this->url("/teams/{$team->id}"), ['name' => $team->name, 'department_id' => null])->assertOk();
        $archive()->assertOk()->assertJsonPath('data.department.status', 'archived');
        $this->putJson($this->url("/departments/{$department->id}"), ['name' => 'A', 'code' => 'A'])->assertConflict();
        $this->postJson($this->url("/departments/{$department->id}/restore"))->assertOk();
    }

    public function test_a_department_head_manages_only_the_teams_of_their_department(): void
    {
        $head = $this->member(OrganizationRole::DepartmentHead);
        $own = $this->department(head: $head);
        $other = $this->department();
        $ownTeam = $this->team($this->owner, ['department_id' => $own->id]);
        $otherTeam = $this->team($this->owner, ['department_id' => $other->id]);
        $member = $this->member();
        $this->actAs($head);

        $create = fn (?int $department) => $this->postJson($this->url('/teams'), ['name' => 'New', 'leader_member_id' => $member->id, 'department_id' => $department]);
        $create($own->id)->assertCreated();
        $create($other->id)->assertForbidden();
        $create(null)->assertForbidden();

        $this->putJson($this->url("/teams/{$ownTeam->id}"), ['name' => 'Renamed', 'department_id' => $own->id])->assertOk();
        $this->putJson($this->url("/teams/{$ownTeam->id}"), ['name' => 'Renamed', 'department_id' => $other->id])->assertForbidden();
        $this->postJson($this->url("/teams/{$ownTeam->id}/members"), ['member_id' => $member->id])->assertCreated();
        $this->postJson($this->url("/teams/{$ownTeam->id}/archive"))->assertOk();
        $this->putJson($this->url("/teams/{$otherTeam->id}"), ['name' => 'Renamed'])->assertForbidden();
        $this->postJson($this->url("/teams/{$otherTeam->id}/members"), ['member_id' => $member->id])->assertForbidden();
        $this->putJson($this->url("/departments/{$own->id}"), ['name' => 'A', 'code' => 'A'])->assertForbidden();
    }

    public function test_a_team_leader_manages_only_their_own_team(): void
    {
        $leader = $this->member();
        $new = $this->member();
        $team = $this->team($leader);
        $department = $this->department();
        $foreign = $this->team($this->owner);
        $this->actAs($leader);

        $this->putJson($this->url("/teams/{$team->id}"), ['name' => 'Better', 'research_focus' => 'Lead'])->assertOk()->assertJsonPath('data.team.research_focus', 'Lead');
        $this->putJson($this->url("/teams/{$team->id}"), ['name' => 'Better', 'department_id' => $department->id])->assertForbidden();
        $this->postJson($this->url("/teams/{$team->id}/members"), ['member_id' => $new->id])->assertCreated();
        $this->postJson($this->url("/teams/{$team->id}/members"), ['member_id' => $new->id])->assertUnprocessable();
        $this->deleteJson($this->url("/teams/{$team->id}/members/{$new->id}"))->assertOk();
        $this->postJson($this->url("/teams/{$team->id}/archive"))->assertForbidden();

        $this->putJson($this->url("/teams/{$foreign->id}"), ['name' => 'Mine'])->assertForbidden();
        $this->postJson($this->url("/teams/{$foreign->id}/members"), ['member_id' => $new->id])->assertForbidden();
        $this->deleteJson($this->url("/teams/{$foreign->id}/members/{$this->owner->id}"))->assertForbidden();
        $this->postJson($this->url('/invitations'), ['email' => 'a@b.org', 'role' => 'member'])->assertForbidden();
    }

    public function test_a_leader_can_only_go_after_a_new_one_is_chosen(): void
    {
        $leader = $this->member();
        $next = $this->member();
        $team = $this->team($leader);
        $this->actAs($this->owner);

        $this->deleteJson($this->url("/teams/{$team->id}/members/{$leader->id}"))->assertConflict();
        $this->putJson($this->url("/teams/{$team->id}/leader"), ['member_id' => $next->id])->assertOk()->assertJsonPath('data.team.leader.member_id', $next->id);
        $this->assertSame(1, $team->leaders()->count());
        $this->assertSame('member', $team->members()->findOrFail($leader->id)->pivot->role);
        $this->deleteJson($this->url("/teams/{$team->id}/members/{$leader->id}"))->assertOk();
        $log = $this->lastLog('team_leader_changed');
        $this->assertSame([$leader->user->name, $next->user->name], [$log->old_values['leader'], $log->new_values['leader']]);
    }

    public function test_a_member_can_be_in_several_teams_and_leave_one(): void
    {
        $member = $this->member();
        $one = $this->team($this->owner);
        $two = $this->team($this->owner);
        $one->members()->attach($member->id);
        $two->members()->attach($member->id);
        $this->actAs($member);

        $this->getJson($this->url('/teams?mine=1'))->assertJsonPath('meta.total', 2);
        $this->deleteJson($this->url("/teams/{$one->id}/members/{$member->id}"))->assertOk();
        $this->getJson($this->url('/teams?mine=1'))->assertJsonPath('meta.total', 1);
        $this->deleteJson($this->url("/teams/{$one->id}/members/{$this->owner->id}"))->assertForbidden();
    }

    public function test_an_archived_team_is_closed_until_restored(): void
    {
        $member = $this->member();
        $team = $this->team($member);
        $this->actAs($this->owner);
        $this->postJson($this->url("/teams/{$team->id}/archive"))->assertOk();
        $this->postJson($this->url("/teams/{$team->id}/members"), ['member_id' => $this->owner->id])->assertConflict();
        $this->putJson($this->url("/teams/{$team->id}"), ['name' => 'X'])->assertConflict();

        // The leader of an archived team may leave, but then restoring needs a new one.
        $this->deleteJson($this->url("/members/{$member->id}"))->assertOk();
        $this->postJson($this->url("/teams/{$team->id}/restore"))->assertUnprocessable()->assertJsonValidationErrors('leader_member_id');
        $this->postJson($this->url("/teams/{$team->id}/restore"), ['leader_member_id' => $this->owner->id])->assertOk();
        $this->assertSame($this->owner->id, Team::query()->findOrFail($team->id)->leaders()->sole()->id);
    }

    public function test_a_team_is_not_restored_into_an_archived_department(): void
    {
        $department = $this->department();
        $team = $this->team($this->owner, ['department_id' => $department->id]);
        $this->actAs($this->owner);
        $this->postJson($this->url("/teams/{$team->id}/archive"))->assertOk();
        $this->postJson($this->url("/departments/{$department->id}/archive"))->assertOk();
        $this->postJson($this->url("/teams/{$team->id}/restore"))->assertConflict();
    }
}
