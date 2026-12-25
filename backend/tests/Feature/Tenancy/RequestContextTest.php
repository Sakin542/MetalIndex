<?php

namespace Tests\Feature\Tenancy;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Organizations\OrganizationTestCase;

/** The middleware `tenant`: which organization one request works in. */
class RequestContextTest extends OrganizationTestCase
{
    protected bool $sendsOrganization = false;

    private Organization $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->second = Organization::factory()->create(['name' => 'Second']);
        $this->member(OrganizationRole::Member, $this->second, user: $this->owner->user);

        Route::middleware(['api', 'auth:sanctum', 'active', 'verified', 'tenant'])->prefix('api/v1/test')->group(function () {
            Route::get('projects', fn () => ['names' => Project::query()->pluck('name'), 'id' => TenantContext::current()->id()]);
            Route::get('fails', fn () => throw new \RuntimeException('x'));
            Route::get('stream', fn () => response()->streamDownload(function () {
                echo Project::query()->pluck('name')->implode(',');
            }));
        });
        foreach ([$this->org, $this->second] as $organization) {
            Project::factory()->create(['organization_id' => $organization->id, 'name' => $organization->name]);
        }
    }

    public function test_a_request_works_in_the_organization_of_its_header(): void
    {
        $this->actAs($this->owner);

        foreach ([$this->org, $this->second] as $organization) {
            $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => $organization->id])->assertOk()
                ->assertExactJson(['names' => [$organization->name], 'id' => $organization->id]);
            $this->assertSame($organization->name, $this->get(self::API.'/test/stream', ['X-Organization-Id' => $organization->id])->streamedContent());
        }
    }

    public function test_a_missing_or_invalid_organization_gives_an_error_with_a_code(): void
    {
        $foreign = Organization::factory()->create();
        $this->actAs($this->owner);

        $this->getJson(self::API.'/test/projects')->assertStatus(400)->assertJsonPath('code', 'organization_required')->assertJsonPath('success', false);

        foreach ([$foreign->id, 999999, 'abc', "0{$this->org->id}", '-1', '1 or 1=1', "{$this->org->id},{$this->second->id}", str_repeat('9', 40)] as $bad) {
            $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => $bad])->assertNotFound()->assertExactJson(['success' => false, 'message' => 'Organization not found.', 'code' => 'organization_not_found']);
        }
    }

    public function test_the_organization_in_the_address_must_be_the_one_in_the_header(): void
    {
        $this->actAs($this->owner);

        $this->getJson($this->url(), ['X-Organization-Id' => $this->org->id])->assertOk();
        $this->getJson($this->url())->assertStatus(400)->assertJsonPath('code', 'organization_required');
        // Both are the user's own; the request is still ambiguous.
        $this->getJson($this->url(), ['X-Organization-Id' => $this->second->id])->assertNotFound()->assertJsonPath('code', 'organization_not_found');
    }

    public function test_guests_and_unverified_users_are_refused_before_the_organization_is_looked_at(): void
    {
        $this->fromSpa()->getJson(self::API.'/test/projects')->assertUnauthorized();
        $this->owner->user->forceFill(['email_verified_at' => null])->save();
        $this->actAs($this->owner);
        $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => 999999])->assertForbidden()->assertJsonMissingPath('code');
    }

    public function test_losing_the_membership_ends_access_with_the_next_request_in_that_organization_only(): void
    {
        $this->actAs($this->owner);
        $here = ['X-Organization-Id' => $this->org->id];
        $there = ['X-Organization-Id' => $this->second->id];

        foreach ([MembershipStatus::Suspended, MembershipStatus::Removed, MembershipStatus::Left] as $status) {
            $this->owner->forceFill(['status' => MembershipStatus::Active])->save();
            $this->getJson(self::API.'/test/projects', $here)->assertOk();
            $this->owner->forceFill(['status' => $status])->save();

            $this->getJson(self::API.'/test/projects', $here)->assertNotFound()->assertJsonPath('code', 'organization_not_found');
            $this->getJson(self::API.'/test/projects', $there)->assertOk();
        }
    }

    public function test_a_suspended_organization_is_closed_to_its_members_at_once(): void
    {
        $this->actAs($this->owner);
        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();

        foreach (['/test/projects', "/organizations/{$this->org->id}", "/organizations/{$this->org->id}/members"] as $path) {
            $this->getJson(self::API.$path, ['X-Organization-Id' => $this->org->id])->assertForbidden()
                ->assertJsonPath('code', 'organization_suspended')
                ->assertJsonPath('message', 'This organization is suspended. Please contact your MetalIndex administrator.');
        }
        $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => $this->second->id])->assertOk();
        // The switcher still names it, so the app can explain what happened.
        $this->getJson(self::API.'/auth/organizations')->assertOk()->assertJsonCount(2, 'data.organizations')->assertJsonFragment(['status' => 'suspended']);

        $this->org->forceFill(['status' => OrganizationStatus::Archived])->save();
        $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => $this->org->id])->assertOk();
    }

    public function test_nothing_is_left_over_after_a_request_even_after_an_error(): void
    {
        $this->actAs($this->owner);
        $context = TenantContext::current();
        $this->useOrganization(null);

        $this->getJson(self::API.'/test/projects', ['X-Organization-Id' => $this->org->id])->assertOk();
        $this->assertNull($context->id());
        $this->getJson(self::API.'/test/fails', ['X-Organization-Id' => $this->org->id])->assertStatus(500);
        $this->assertNull($context->id());
        $this->getJson(self::API.'/test/projects')->assertStatus(400);
    }
}
