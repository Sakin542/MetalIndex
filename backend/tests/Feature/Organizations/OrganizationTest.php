<?php

namespace Tests\Feature\Organizations;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class OrganizationTest extends OrganizationTestCase
{
    private const NEW = ['name' => 'Soil Lab', 'code' => 'soil-1', 'organization_type' => 'laboratory', 'country' => 'BD'];

    public function test_a_platform_admin_creates_lists_and_edits_organizations(): void
    {
        $this->platformAdmin();

        $id = $this->postJson(self::API.'/organizations', [...self::NEW, 'website' => 'https://soil.example', 'status' => 'archived'])
            ->assertCreated()->assertJsonPath('data.organization.code', 'SOIL-1')
            ->assertJsonPath('data.organization.status', 'active')
            ->json('data.organization.id');
        $this->assertSame($id, $this->lastLog('organization_created')->organization_id);

        $this->postJson(self::API.'/organizations', self::NEW)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(self::API.'/organizations', [...self::NEW, 'code' => 'B', 'website' => 'javascript:alert(1)', 'organization_type' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors(['website', 'organization_type']);

        $this->getJson(self::API.'/organizations?search=soil')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/organizations?owner=missing')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);

        // The profile belongs to the organization: its Owner edits it.
        $edit = [...self::NEW, 'name' => 'Soil Laboratory'];
        $this->putJson(self::API."/organizations/{$id}", $edit)->assertNotFound();
        $this->actAs($this->member(OrganizationRole::Owner, Organization::query()->findOrFail($id)));
        $this->putJson(self::API."/organizations/{$id}", $edit)->assertOk();
        $log = $this->lastLog('organization_updated');
        $this->assertSame([['name' => 'Soil Lab'], ['name' => 'Soil Laboratory']], [$log->old_values, $log->new_values]);
    }

    #[DataProvider('nonAdmins')]
    public function test_only_a_platform_admin_can_list_create_or_control_organizations(UserRole $role): void
    {
        $this->owner->user->setRole($role);
        $this->actAs($this->owner);

        $this->getJson(self::API.'/organizations')->assertForbidden();
        $this->postJson(self::API.'/organizations', self::NEW)->assertForbidden();
        $this->postJson($this->url('/suspend'), ['reason' => 'Because'])->assertForbidden();
        $this->postJson($this->url('/restore'))->assertForbidden();
        $this->postJson($this->url('/owner'), ['email' => 'a@b.org'])->assertForbidden();
    }

    public static function nonAdmins(): array
    {
        return array_map(fn (UserRole $r) => [$r], [UserRole::ProjectManager, UserRole::Researcher, UserRole::LabAnalyst, UserRole::Viewer]);
    }

    public function test_guests_get_401_and_unverified_users_403(): void
    {
        $this->fromSpa()->getJson($this->url())->assertUnauthorized();
        $this->owner->user->forceFill(['email_verified_at' => null])->save();
        $this->actAs($this->owner);
        $this->getJson($this->url())->assertForbidden();
    }

    #[DataProvider('viewers')]
    public function test_every_member_sees_the_organization_and_only_managers_edit_it(OrganizationRole $role, bool $mayEdit): void
    {
        $this->as($role);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.organization.my_role', $role->value)
            ->assertJsonPath('data.organization.permissions', array_map(fn ($p) => $p->value, $role->permissions()));
        $this->getJson($this->url('/overview'))->assertOk()->assertJsonPath('data.members', $role === OrganizationRole::Owner ? 1 : 2)
            ->assertJsonPath('data.pending_invitations', $mayEdit ? 0 : null);
        $this->getJson($this->url('/roles'))->assertOk()->assertJsonCount(4, 'data.roles')->assertJsonCount(11, 'data.permissions');

        $edit = ['name' => 'New name', 'organization_type' => 'university', 'country' => 'BD'];
        $mayEdit ? $this->putJson($this->url(), $edit)->assertOk() : $this->putJson($this->url(), $edit)->assertForbidden();
        $this->getJson($this->url('/activity'))->assertStatus($mayEdit ? 200 : 403);
        // Status and short code are not theirs to change.
        if ($mayEdit) {
            $this->putJson($this->url(), [...$edit, 'code' => 'OTHER'])->assertUnprocessable()->assertJsonValidationErrors('code');
        }
    }

    public static function viewers(): array
    {
        return [
            'owner' => [OrganizationRole::Owner, true],
            'admin' => [OrganizationRole::Admin, true],
            'department head' => [OrganizationRole::DepartmentHead, false],
            'member' => [OrganizationRole::Member, false],
        ];
    }

    public function test_a_platform_admin_controls_the_status_without_seeing_what_is_inside(): void
    {
        $this->platformAdmin();

        foreach ([['/suspend', ['reason' => 'Unpaid']], ['/restore', []], ['/archive', ['current_password' => self::PASSWORD]]] as [$path, $data]) {
            $body = $this->postJson($this->url($path), $data)->assertOk()->json('data.organization');
            $this->assertSame([], array_intersect(['my_role', 'permissions', 'preferences', 'head_of'], array_keys($body)));
        }
        $this->getJson($this->url())->assertNotFound();
        $this->getJson($this->url('/members'))->assertNotFound();
    }

    public function test_an_archived_organization_is_read_only(): void
    {
        $member = $this->member();
        $department = $this->department();
        $this->platformAdmin();
        $this->postJson($this->url('/suspend'))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->url('/suspend'), ['reason' => 'Unpaid membership'])->assertOk()->assertJsonPath('data.organization.status', 'suspended');
        $this->assertSame('Unpaid membership', $this->lastLog('organization_suspended')->reason);
        $this->postJson($this->url('/archive'), ['current_password' => self::PASSWORD])->assertOk()->assertJsonPath('data.organization.status', 'archived');

        $this->actAs($this->owner);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.organization.permissions', ['organization.view', 'members.view']);
        $this->getJson($this->url('/members'))->assertOk();
        $edit = ['name' => 'New', 'organization_type' => 'ngo', 'country' => 'BD'];
        foreach ([
            ['putJson', '', $edit],
            ['putJson', '/settings', ['language' => 'bn']],
            ['postJson', '/invitations', ['email' => 'x@y.org', 'role' => 'member']],
            ['postJson', '/departments', ['name' => 'A', 'code' => 'A']],
            ['putJson', "/departments/{$department->id}", ['name' => 'A', 'code' => 'A']],
            ['postJson', '/teams', ['name' => 'A', 'leader_member_id' => $member->id]],
            ['putJson', "/members/{$member->id}/role", ['role' => 'admin']],
            ['deleteJson', "/members/{$member->id}", []],
            ['postJson', '/transfer-ownership', ['member_id' => $member->id, 'current_password' => self::PASSWORD]],
            ['postJson', '/archive', ['current_password' => self::PASSWORD]],
        ] as [$method, $path, $data]) {
            $this->{$method}($this->url($path), $data)->assertForbidden()
                ->assertJsonPath('message', 'This organization is archived, so nothing in it can be changed.');
        }

        $this->platformAdmin();
        $this->postJson($this->url('/restore'))->assertOk()->assertJsonPath('data.organization.status', 'active');
        $this->postJson($this->url('/restore'))->assertConflict();
        $this->actAs($this->owner);
        $this->putJson($this->url(), $edit)->assertOk();
    }

    public function test_archiving_needs_the_owner_and_the_password(): void
    {
        $this->as(OrganizationRole::Admin);
        $this->postJson($this->url('/archive'), ['current_password' => self::PASSWORD])->assertForbidden();

        $this->actAs($this->owner);
        $this->postJson($this->url('/archive'))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson($this->url('/archive'), ['current_password' => 'wrong'])->assertUnprocessable();
        $this->assertSame(OrganizationStatus::Active, $this->org->fresh()->status);
        $this->postJson($this->url('/archive'), ['current_password' => self::PASSWORD])->assertOk();
        $this->assertSame(OrganizationStatus::Archived, $this->org->fresh()->status);
        $this->assertStringNotContainsString(self::PASSWORD, ActivityLog::query()->get()->toJson());
    }

    public function test_a_platform_admin_assigns_the_first_owner(): void
    {
        $member = $this->member();
        $this->owner->forceFill(['role' => OrganizationRole::Member])->save();
        $this->platformAdmin();

        // Already a member: Owner right away.
        $this->postJson($this->url('/owner'), ['email' => strtoupper($member->user->email)])->assertOk();
        $this->assertSame(OrganizationRole::Owner, $member->fresh()->role);
        $this->assertSame('owner', $this->lastLog('member_role_changed')->new_values['role']);

        // Only the first one: an Owner decides about more.
        $this->postJson($this->url('/owner'), ['email' => $this->owner->user->email])->assertConflict();
    }

    public function test_an_outsider_becomes_the_first_owner_by_accepting(): void
    {
        $empty = Organization::factory()->create();
        $person = $this->user();
        $this->platformAdmin();
        $this->postJson($this->url('/owner', $empty), ['email' => $person->email])->assertCreated();
        $this->assertDatabaseMissing('organization_members', ['organization_id' => $empty->id]);
        $token = $this->token();

        $this->actAs($person);
        $this->postJson(self::API.'/auth/invitations/join', ['token' => $token])->assertOk();
        $this->assertDatabaseHas('organization_members', ['organization_id' => $empty->id, 'user_id' => $person->id, 'role' => 'owner', 'status' => 'active']);
        $this->assertSame(UserRole::Viewer, $person->fresh()->primaryRole());
    }

    public function test_one_person_has_different_roles_and_switches_between_organizations(): void
    {
        $second = Organization::factory()->create(['name' => 'Second']);
        $user = $this->owner->user;
        $this->member(OrganizationRole::Member, $second, [], $user);
        $third = Organization::factory()->create();
        $this->actAs($user);

        $this->getJson(self::API.'/auth/organizations')->assertOk()->assertJsonCount(2, 'data.organizations')
            ->assertJsonPath('data.current_organization_id', $this->org->id);
        $this->putJson(self::API.'/auth/organizations/current', ['organization_id' => $second->id])->assertOk();
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.current_organization_id', $second->id);
        $this->putJson(self::API.'/auth/organizations/current', ['organization_id' => $third->id])->assertNotFound();

        $edit = ['name' => 'X1', 'organization_type' => 'ngo', 'country' => 'BD'];
        $this->putJson($this->url(), $edit)->assertOk();
        $this->putJson($this->url('', $second), $edit)->assertForbidden();
        $this->getJson($this->url('/settings', $second))->assertForbidden();
    }

    public function test_a_suspended_or_ended_membership_gives_no_access(): void
    {
        foreach ([MembershipStatus::Suspended, MembershipStatus::Left, MembershipStatus::Removed] as $status) {
            $member = $this->member(OrganizationRole::Admin, attributes: ['status' => $status]);
            $member->user->forceFill(['organization_id' => $this->org->id])->save();
            $this->actAs($member);
            $this->getJson($this->url())->assertNotFound();
            $this->getJson(self::API.'/auth/organizations')->assertJsonCount(0, 'data.organizations')->assertJsonPath('data.current_organization_id', null);
        }
    }

    public function test_the_logo_is_private_and_must_be_a_small_picture(): void
    {
        Storage::fake('local');
        $this->actAs($this->owner);

        $this->post($this->url('/logo'), ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertUnprocessable();
        $this->post($this->url('/logo'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertUnprocessable();
        $this->post($this->url('/logo'), ['logo' => UploadedFile::fake()->image('logo.png')->size(3000)])->assertUnprocessable();
        $url = $this->post($this->url('/logo'), ['logo' => UploadedFile::fake()->image('logo.png', 80, 80)])->assertOk()->json('data.organization.logo_url');
        $this->get(self::API.$url)->assertOk()->assertHeader('content-type', 'image/png');

        $this->actAs($this->user());
        $this->getJson(self::API.$url)->assertNotFound();
        $this->as(OrganizationRole::Member);
        $this->get(self::API.$url)->assertOk();
        $this->deleteJson($this->url('/logo'))->assertForbidden();
        $this->actAs($this->owner);
        $this->deleteJson($this->url('/logo'))->assertOk()->assertJsonPath('data.organization.logo_url', null);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_organization_role_never_gives_platform_rights(): void
    {
        $this->actAs($this->owner);
        $this->getJson(self::API.'/users')->assertForbidden();
        $this->getJson(self::API.'/activity-logs')->assertForbidden();
        $this->assertFalse($this->owner->user->can('members.view'));
        $this->assertFalse($this->owner->user->can('organization.view'));
    }

    public function test_an_organization_whose_only_owner_is_blocked_is_listed_as_without_owner(): void
    {
        User::query()->whereKey($this->owner->user_id)->update(['status' => UserStatus::Deactivated->value]);
        $this->platformAdmin();
        $this->getJson(self::API.'/organizations?owner=missing')->assertOk()->assertJsonPath('data.0.id', $this->org->id)->assertJsonPath('data.0.has_owner', false);
    }
}
