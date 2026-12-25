<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\SupportAccess;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Organizations\OrganizationTestCase;

/** A platform administrator looks into an organization: announced, read-only, limited in time. */
class SupportAccessTest extends OrganizationTestCase
{
    private const REASON = ['reason' => 'Ticket 4711: members list is empty'];

    public function test_being_a_platform_admin_alone_gives_no_access(): void
    {
        $this->platformAdmin();

        foreach (['', '/overview', '/members', '/activity', '/settings', '/departments', '/teams', '/invitations', '/usage'] as $path) {
            $this->getJson($this->url($path))->assertNotFound()->assertJsonPath('code', 'organization_not_found');
        }
        // Running the platform does not need a look inside.
        $this->getJson(self::API.'/organizations')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.members_count', 1);
    }

    public function test_a_visit_needs_a_reason_opens_everything_for_reading_and_is_visible_to_the_owner(): void
    {
        $department = $this->department();
        $admin = $this->platformAdmin();
        $this->postJson($this->url('/support-access'))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->url('/support-access'), ['reason' => 'x'])->assertUnprocessable();
        $this->freezeSecond();
        $this->postJson($this->url('/support-access'), self::REASON)->assertCreated()
            ->assertJsonPath('data.support_visit.organization.id', $this->org->id)
            ->assertJsonPath('data.support_visit.expires_at', now()->addMinutes(60)->toIso8601String());

        foreach (['', '/overview', '/members', '/activity', '/settings', '/departments', '/teams', '/invitations', '/usage'] as $path) {
            $this->getJson($this->url($path))->assertOk();
        }
        $this->getJson($this->url())->assertJsonPath('data.organization.my_role', null)->assertJsonPath('data.organization.permissions', ['organization.view', 'members.view']);
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.support_visit.reason', self::REASON['reason'])->assertJsonPath('data.organizations', []);

        foreach ([
            ['PUT', '', ['name' => 'X', 'organization_type' => 'ngo', 'country' => 'BD']],
            ['POST', '/departments', ['name' => 'A', 'code' => 'A']],
            ['PUT', "/departments/{$department->id}", ['name' => 'A', 'code' => 'A']],
            ['POST', '/invitations', ['email' => 'a@b.org', 'role' => 'member']],
            ['DELETE', "/members/{$this->owner->id}", []],
            ['PUT', '/settings', ['language' => 'bn']],
            ['DELETE', '/logo', []],
        ] as [$method, $path, $data]) {
            $this->json($method, $this->url($path), $data)->assertForbidden()->assertJsonPath('code', 'support_read_only');
        }

        $this->deleteJson(self::API.'/support-access')->assertOk();
        $this->getJson($this->url())->assertNotFound();

        $this->actAs($this->owner);
        $entries = collect($this->getJson($this->url('/activity'))->assertOk()->json('data'))->keyBy('action');
        $this->assertSame([$admin->name, self::REASON['reason']], [$entries['support_access_started']['user'], $entries['support_access_started']['reason']]);
        $this->assertArrayHasKey('support_access_ended', $entries->all());
    }

    public function test_a_visit_opens_one_organization_for_one_person(): void
    {
        $other = Organization::factory()->create();
        $this->visitingAdmin();
        $this->getJson($this->url('', $other))->assertNotFound();

        // A second visit ends the first one.
        $this->postJson($this->url('/support-access', $other), self::REASON)->assertCreated();
        $this->getJson($this->url('', $other))->assertOk();
        $this->getJson($this->url())->assertNotFound();
        $this->lastLog('support_access_ended');

        $this->platformAdmin(); // somebody else
        $this->getJson($this->url('', $other))->assertNotFound();
    }

    public function test_a_visit_ends_by_itself_and_that_is_logged(): void
    {
        $this->visitingAdmin();
        $this->travel(59)->minutes();
        $this->getJson($this->url())->assertOk();
        $this->travel(2)->minutes();
        $this->getJson($this->url())->assertNotFound();
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.support_visit', null);

        Artisan::call('metalindex:end-support-visits');
        Artisan::call('metalindex:end-support-visits');
        $this->assertSame($this->org->id, $this->lastLog('support_access_ended')->organization_id);
        $visit = SupportAccess::query()->sole();
        $this->assertTrue($visit->ended_at->equalTo($visit->expires_at));
        $this->assertDatabaseCount('activity_logs', 2);
    }

    public function test_losing_the_admin_role_ends_the_visit(): void
    {
        $admin = $this->visitingAdmin();
        $admin->setRole(UserRole::Researcher);
        $this->getJson($this->url())->assertNotFound();
    }

    #[DataProvider('others')]
    public function test_nobody_else_can_visit(UserRole $role): void
    {
        $this->actAs($this->user($role));
        $this->postJson($this->url('/support-access'), self::REASON)->assertNotFound();
        $this->deleteJson(self::API.'/support-access')->assertForbidden();

        $this->owner->user->setRole($role);
        $this->actAs($this->owner);
        $this->postJson($this->url('/support-access'), self::REASON)->assertForbidden();
        $this->assertDatabaseCount('support_accesses', 0);
    }

    public static function others(): array
    {
        return array_map(fn (UserRole $r) => [$r], [UserRole::ProjectManager, UserRole::Researcher, UserRole::LabAnalyst, UserRole::Viewer]);
    }

    public function test_an_admin_who_is_a_member_works_with_that_role_only(): void
    {
        $admin = $this->user(UserRole::Admin);
        $this->member(OrganizationRole::Member, user: $admin);
        $this->actAs($admin);

        $this->postJson($this->url('/support-access'), self::REASON)->assertConflict();
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.organization.my_role', 'member');
        $this->getJson($this->url('/activity'))->assertForbidden();
        $this->getJson($this->url('/members'))->assertOk()->assertDontSee($this->owner->user->email);
    }

    public function test_a_suspended_organization_can_be_visited(): void
    {
        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();
        $this->visitingAdmin();
        $this->getJson($this->url('/members'))->assertOk();
    }
}
