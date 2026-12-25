<?php

namespace Tests\Feature\Organizations;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/** Data from before STEP 07. */
class OrganizationUpgradeTest extends OrganizationTestCase
{
    private function convert(): void
    {
        (require database_path('migrations/2026_12_25_000013_convert_organization_links_to_memberships.php'))->up();
    }

    public function test_organization_links_become_memberships_and_nobody_is_guessed_as_owner(): void
    {
        $old = Organization::factory()->create();
        $linked = $this->user();
        $linked->forceFill(['organization_id' => $old->id])->save();
        $free = $this->user();

        $this->convert();
        $this->convert(); // running it again changes nothing

        $this->assertDatabaseHas('organization_members', ['organization_id' => $old->id, 'user_id' => $linked->id, 'role' => 'member', 'status' => 'active']);
        $this->assertSame(1, DB::table('organization_members')->where('organization_id', $old->id)->count());
        $this->assertDatabaseMissing('organization_members', ['user_id' => $free->id]);
        $this->assertSame(1, DB::table('activity_logs')->where('organization_id', $old->id)->count());

        $this->platformAdmin();
        $this->getJson(self::API.'/organizations?owner=missing')->assertOk()->assertJsonPath('data.0.id', $old->id);
        $this->actAs($linked);
        $this->getJson($this->url('', $old))->assertOk();
        $this->actAs($free);
        $this->getJson(self::API.'/auth/organizations')->assertOk()->assertJsonCount(0, 'data.organizations');
    }

    public function test_platform_wide_organization_permissions_stay_with_admins(): void
    {
        $viewer = Role::findBySlug('viewer');
        $viewer->permissions()->attach(Permission::query()->where('slug', 'organizations.view')->value('id'));
        $this->convert();
        $this->assertFalse($viewer->permissions()->where('slug', 'organizations.view')->exists());
        $this->assertTrue(Role::findBySlug('admin')->permissions()->where('slug', 'organizations.view')->exists());
    }
}
