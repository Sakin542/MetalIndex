<?php

namespace Tests\Feature\Organizations;

use App\Enums\OrganizationRole;
use App\Models\Department;
use App\Models\Organization;
use App\Models\UserInvitation;

/** Changing IDs in the address or the body never reaches another organization. */
class IsolationTest extends OrganizationTestCase
{
    public function test_every_route_of_another_organization_answers_404(): void
    {
        $member = $this->member();
        $department = $this->department();
        $team = $this->team($member);
        $this->actAs($this->owner);
        $this->postJson($this->url('/invitations'), ['email' => 'x@y.org', 'role' => 'member'])->assertCreated();
        $invitation = UserInvitation::query()->sole();

        $other = Organization::factory()->create();
        $stranger = $this->member(OrganizationRole::Owner, $other);
        $this->actAs($stranger);

        $routes = [
            ['GET', ''], ['PUT', ''], ['GET', '/overview'], ['GET', '/activity'], ['GET', '/roles'], ['GET', '/logo'], ['POST', '/logo'], ['DELETE', '/logo'],
            ['POST', '/suspend'], ['POST', '/archive'], ['POST', '/restore'], ['POST', '/owner'], ['POST', '/transfer-ownership'], ['POST', '/leave'],
            ['GET', '/settings'], ['PUT', '/settings'], ['GET', '/settings/field'], ['PUT', '/settings/field'], ['GET', '/usage'], ['POST', '/support-access'],
            ['GET', '/members'], ['GET', "/members/{$member->id}"], ['PUT', "/members/{$member->id}/role"], ['PUT', "/members/{$member->id}/department"],
            ['POST', "/members/{$member->id}/suspend"], ['POST', "/members/{$member->id}/reactivate"], ['DELETE', "/members/{$member->id}"],
            ['GET', '/invitations'], ['POST', '/invitations'], ['POST', "/invitations/{$invitation->id}/resend"], ['POST', "/invitations/{$invitation->id}/cancel"],
            ['GET', '/departments'], ['POST', '/departments'], ['GET', "/departments/{$department->id}"], ['PUT', "/departments/{$department->id}"],
            ['POST', "/departments/{$department->id}/archive"], ['POST', "/departments/{$department->id}/restore"],
            ['GET', '/teams'], ['POST', '/teams'], ['GET', "/teams/{$team->id}"], ['PUT', "/teams/{$team->id}"], ['POST', "/teams/{$team->id}/archive"],
            ['POST', "/teams/{$team->id}/restore"], ['GET', "/teams/{$team->id}/members"], ['POST', "/teams/{$team->id}/members"],
            ['DELETE', "/teams/{$team->id}/members/{$member->id}"], ['PUT', "/teams/{$team->id}/leader"],
        ];
        // Nothing is forgotten when a route is added later.
        $registered = collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/organizations/{organization}'))->count();
        $this->assertCount($registered, $routes);

        foreach ($routes as [$method, $path]) {
            $this->json($method, $this->url($path))->assertNotFound()->assertJsonPath('message', 'Organization not found.');
        }
        // The same answer for an organization that does not exist, so numbers cannot be probed.
        $this->getJson(self::API.'/organizations/999999/departments/1')->assertNotFound()->assertJsonPath('message', 'Organization not found.');
        $this->getJson($this->url('/departments/999999'))->assertNotFound()->assertJsonPath('message', 'Organization not found.');

        // Records of another organization below the own one.
        foreach (["/members/{$member->id}", "/departments/{$department->id}", "/teams/{$team->id}", "/teams/{$team->id}/members"] as $path) {
            $this->getJson($this->url($path, $other))->assertNotFound();
        }
        $this->postJson($this->url("/invitations/{$invitation->id}/cancel", $other))->assertNotFound();
        $this->assertSame('pending', $invitation->fresh()->status());
    }

    public function test_ids_of_another_organization_in_the_body_are_refused(): void
    {
        $other = Organization::factory()->create();
        $foreignMember = $this->member(organization: $other);
        $foreignDepartment = Department::factory()->create(['organization_id' => $other->id]);
        $team = $this->team($this->member());
        $this->actAs($this->owner);

        $this->postJson($this->url('/teams'), ['name' => 'T', 'leader_member_id' => $foreignMember->id])->assertJsonValidationErrors('leader_member_id');
        $this->postJson($this->url('/teams'), ['name' => 'T', 'leader_member_id' => $this->owner->id, 'department_id' => $foreignDepartment->id])->assertJsonValidationErrors('department_id');
        $this->postJson($this->url("/teams/{$team->id}/members"), ['member_id' => $foreignMember->id])->assertJsonValidationErrors('member_id');
        $this->putJson($this->url("/teams/{$team->id}/leader"), ['member_id' => $foreignMember->id])->assertJsonValidationErrors('member_id');
        $this->postJson($this->url('/departments'), ['name' => 'D', 'code' => 'D', 'head_member_id' => $foreignMember->id])->assertJsonValidationErrors('head_member_id');
        $this->postJson($this->url('/invitations'), ['email' => 'a@b.org', 'role' => 'member', 'department_id' => $foreignDepartment->id])->assertJsonValidationErrors('department_id');
        $this->postJson($this->url('/transfer-ownership'), ['member_id' => $foreignMember->id, 'current_password' => self::PASSWORD])->assertJsonValidationErrors('member_id');

        // organization_id in the body is simply not a thing.
        $id = $this->postJson($this->url('/departments'), ['name' => 'D', 'code' => 'D', 'organization_id' => $other->id])->assertCreated()->json('data.department.id');
        $this->assertSame($this->org->id, Department::query()->findOrFail($id)->organization_id);
    }

    public function test_the_activity_list_shows_only_the_own_organization(): void
    {
        $other = Organization::factory()->create();
        $stranger = $this->member(OrganizationRole::Owner, $other);
        $this->actAs($stranger);
        $this->postJson($this->url('/departments', $other), ['name' => 'Hidden unit', 'code' => 'HID'])->assertCreated();
        $this->actAs($this->owner);
        $this->postJson($this->url('/departments'), ['name' => 'Own unit', 'code' => 'OWN'])->assertCreated();

        $this->getJson($this->url('/activity'))->assertOk()->assertJsonPath('meta.total', 1)->assertSee('Own unit')->assertDontSee('Hidden unit')->assertDontSee('ip_address');
    }
}
