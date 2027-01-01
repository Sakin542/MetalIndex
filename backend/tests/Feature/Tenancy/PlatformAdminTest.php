<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\UserRole;
use App\Models;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Projects\ProjectTestCase;

/** A platform administrator works in every organization like its Owner, and in every project like its manager. */
class PlatformAdminTest extends ProjectTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->platformAdmin();
    }

    public function test_every_organization_is_listed_own_ones_first_and_can_be_chosen(): void
    {
        $first = Organization::factory()->create(['name' => 'Alpha Lab']);
        $own = Organization::factory()->create(['name' => 'Zeta Lab']);
        $this->member(organization: $own, user: $this->admin);

        $rows = $this->getJson(self::API.'/auth/organizations')->assertOk()->json('data.organizations');
        $this->assertSame([$own->id, $first->id, $this->org->id], array_column($rows, 'id'));
        $this->assertSame([['owner', true], ['owner', false], ['owner', false]], array_map(fn ($r) => [$r['role'], $r['is_member']], $rows));
        $this->assertSame('Administrator', $rows[1]['role_label']);

        $this->putJson(self::API.'/auth/organizations/current', ['organization_id' => $this->org->id])->assertOk();
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.current_organization_id', $this->org->id);
    }

    public function test_the_organization_opens_with_every_permission(): void
    {
        foreach (['', '/overview', '/members', '/activity', '/settings', '/departments', '/teams', '/invitations', '/usage'] as $path) {
            $this->ask('GET', "/organizations/{$this->org->id}{$path}")->assertOk();
        }
        $this->ask('GET', "/organizations/{$this->org->id}")
            ->assertJsonPath('data.organization.my_role', 'owner')->assertJsonPath('data.organization.is_member', false)
            ->assertJsonPath('data.organization.permissions', array_column(OrganizationPermission::cases(), 'value'));
        $this->ask('POST', "/organizations/{$this->org->id}/departments", ['name' => 'Soil', 'code' => 'SOIL'])->assertCreated();
        $this->ask('PUT', "/organizations/{$this->org->id}/settings", ['language' => 'bn'])->assertOk();
        $member = $this->member();
        $this->ask('PUT', "/organizations/{$this->org->id}/members/{$member->id}/role", ['role' => 'admin'])->assertOk();
        $this->ask('DELETE', "/organizations/{$this->org->id}/members/{$member->id}")->assertOk();
    }

    public function test_a_lower_role_in_the_organization_or_project_takes_nothing_away(): void
    {
        $this->member(OrganizationRole::Member, user: $this->admin);
        $this->project->members()->attach($this->admin->id, ['member_role' => 'viewer']);
        $this->ask('GET', "/organizations/{$this->org->id}")->assertJsonPath('data.organization.my_role', 'owner')->assertJsonPath('data.organization.is_member', true);
        $this->ask('PUT', $this->path, ['name' => 'Changed', 'version' => $this->version()])->assertOk();
    }

    public function test_every_part_of_a_project_can_be_changed(): void
    {
        $can = $this->ask('GET', $this->path)->assertOk()->json('data.can');
        $this->assertSame(['delete', 'archive', 'restore'], array_keys(array_filter($can, fn ($allowed) => ! $allowed)), 'Only what the status rules out.');
        $this->ask('PUT', $this->path, ['name' => 'Changed', 'version' => $this->version()])->assertOk();
        $this->ask('POST', "{$this->path}/objectives", ['title' => 'New'])->assertCreated();
        $this->ask('POST', "{$this->path}/milestones", ['title' => 'x', 'category' => 'planning', 'start_date' => '2026-02-01', 'due_date' => '2026-02-02'])->assertCreated();
        $person = $this->newcomer();
        $this->ask('POST', "{$this->path}/members", ['user_id' => $person->id, 'member_role' => 'researcher'])->assertCreated();
        $this->ask('DELETE', "{$this->path}/members/{$person->id}")->assertOk();
        $this->ask('POST', "{$this->path}/status", ['status' => 'completed', 'reason' => 'x'])->assertOk();
        $this->ask('POST', "{$this->path}/archive", ['reason' => 'x'])->assertOk();
        $this->ask('POST', "{$this->path}/restore")->assertOk();
    }

    public function test_records_are_created_and_results_signed_off_and_approved(): void
    {
        $site = $this->site();
        $id = $this->ask('POST', "{$this->path}/samples", ['sampling_site_id' => $site->id, 'sample_type' => 'surface_water', 'collection_date' => '2026-02-01', 'collection_time' => '10:00', 'collected_by' => $this->researcher->id, 'depth_top' => 0.3, 'depth_unit' => 'm', 'containers' => [['type' => 'hdpe_bottle']]])->assertCreated()->json('data.id');
        $this->ask('GET', "/samples/{$id}")->assertOk();
        $this->ask('GET', '/sites')->assertOk()->assertJsonPath('data.0.id', $site->id);
        $laboratory = $this->ask('POST', '/laboratories', ['name' => 'Central', 'country' => 'BD'])->assertCreated()->json('data.id');
        $method = $this->ask('POST', '/analytical-methods', ['method_code' => 'M-1', 'name' => 'ICP-MS', 'technique' => 'ICP-MS', 'kind' => 'measurement'])->assertCreated()->json('data.id');
        $result = $this->ask('POST', '/measurements', [
            'sample_id' => $id, 'heavy_metal_id' => Models\HeavyMetal::query()->where('symbol', 'Pb')->value('id'), 'laboratory_id' => $laboratory, 'analytical_method_id' => $method,
            'measured_value' => 0.05, 'unit' => 'mg/L', 'measurement_date' => '2026-03-05',
        ])->assertCreated()->json('data.id');
        $this->ask('POST', "/measurements/{$result}/sign-off")->assertOk();
        $this->ask('POST', "/measurements/{$result}/review", ['decision' => 'approved'])->assertOk();
    }

    public function test_a_new_project_has_its_creator_as_active_manager_and_can_start(): void
    {
        $id = $this->draft(['start_date' => '2026-01-01']);
        $this->ask('GET', "/projects/{$id}/members")->assertJsonPath('data.0.id', $this->admin->id)->assertJsonPath('data.0.is_active', true);
        $this->ask('POST', "/projects/{$id}/objectives", ['title' => 'Aim'])->assertCreated();
        $this->ask('PUT', "/projects/{$id}/study-area", ['name' => 'River', 'country' => 'BD', 'version' => 1])->assertOk();
        $this->ask('POST', "/projects/{$id}/status", ['status' => 'active'])->assertOk();

        // The place in the project counts only while the person is an administrator.
        $this->admin->setRole(UserRole::ProjectManager);
        $this->ask('GET', "/projects/{$id}")->assertNotFound();
        $this->assertFalse(Project::query()->findOrFail($id)->activeManagers()->exists());
    }

    public function test_making_a_member_owner_and_leaving_do_not_need_a_membership(): void
    {
        $member = $this->member();
        $this->ask('POST', "/organizations/{$this->org->id}/transfer-ownership", ['member_id' => $member->id, 'current_password' => self::PASSWORD])->assertOk();
        $this->assertSame(OrganizationRole::Owner, $member->fresh()->role);
        $this->assertSame(OrganizationRole::Owner, $this->owner->fresh()->role, 'Nobody loses a role that was not theirs to hand over.');
        $this->ask('POST', "/organizations/{$this->org->id}/leave")->assertForbidden();
    }

    public function test_closed_places_stay_closed_until_they_are_opened_again(): void
    {
        $this->setStatus('completed');
        $this->ask('POST', "{$this->path}/objectives", ['title' => 'New'])->assertConflict();
        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();
        $this->ask('GET', '/projects')->assertOk();
        $this->ask('POST', '/projects', ['name' => 'New'])->assertForbidden();
        $this->ask('POST', "/organizations/{$this->org->id}/restore")->assertOk();
        $this->draft();
    }

    public function test_private_notes_of_others_stay_private(): void
    {
        $note = Models\ResearchNote::factory()->create(['project_id' => $this->project->id, 'is_private' => true]);
        $this->ask('GET', "/research-notes/{$note->id}")->assertNotFound();
    }

    #[DataProvider('others')]
    public function test_nobody_else_enters_a_foreign_organization(UserRole $role): void
    {
        $this->actAs($this->user($role));
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.organizations', []);
        $this->ask('GET', '/projects')->assertNotFound()->assertJsonPath('code', 'organization_not_found');
        $this->putJson(self::API.'/auth/organizations/current', ['organization_id' => $this->org->id])->assertNotFound();
    }

    public static function others(): array
    {
        return array_map(fn (UserRole $r) => [$r], [UserRole::ProjectManager, UserRole::Researcher, UserRole::LabAnalyst, UserRole::Viewer]);
    }
}
