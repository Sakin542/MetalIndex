<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Organizations\OrganizationTestCase;

/** People: who sees whom, and what belongs to one person only. */
class UserIsolationTest extends OrganizationTestCase
{
    public function test_people_find_only_members_of_the_current_organization(): void
    {
        $b = Organization::factory()->create();
        $anna = $this->member(user: $this->user(attributes: ['name' => 'Qxanna Alpha', 'email' => 'anna@example.org']));
        $this->member(organization: $b, user: $this->user(attributes: ['name' => 'Qxanna Beta', 'email' => 'anna@beta.example']));

        $this->actAs($this->owner);
        $this->getJson($this->url('/members?search=Qxanna'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Qxanna Alpha');
        $this->getJson($this->url('/members?search=beta.example'))->assertJsonCount(0, 'data');

        // Contact details only with permission; searching for an address does not reveal it either.
        $this->actAs($this->member());
        $this->getJson($this->url('/members?search=Qxanna'))->assertJsonCount(1, 'data')->assertJsonMissing(['email' => 'anna@example.org']);
        $this->getJson($this->url('/members?search=anna@example.org'))->assertJsonCount(0, 'data');
        $this->getJson($this->url("/members/{$anna->id}"))->assertOk()->assertJsonMissing(['email' => 'anna@example.org']);
        // The list of all users of the platform is for administrators.
        $this->getJson(self::API.'/users?search=Qxanna')->assertForbidden();
    }

    public function test_leaving_one_organization_does_not_touch_another(): void
    {
        $b = Organization::factory()->create();
        $person = $this->user();
        $inA = $this->member(user: $person);
        $this->member(OrganizationRole::Admin, $b, user: $person);

        $this->actAs($person);
        $this->getJson($this->url())->assertOk();
        $inA->forceFill(['status' => 'suspended'])->save();

        $this->getJson($this->url())->assertNotFound()->assertJsonPath('code', 'organization_not_found');
        $this->getJson(self::API."/organizations/{$b->id}")->assertOk();
        $this->getJson(self::API.'/auth/organizations')->assertJsonPath('data.organizations.0.id', $b->id)->assertJsonCount(1, 'data.organizations');
    }

    public function test_own_preferences_come_before_the_organization_and_the_default(): void
    {
        $this->org->settings()->create(['key' => 'timezone', 'value' => 'Asia/Dhaka']);
        $this->org->settings()->create(['key' => 'date_format', 'value' => 'YYYY-MM-DD']);
        $member = $this->member();
        $this->actAs($member);

        $this->putJson(self::API.'/auth/preferences', ['date_format' => 'DD MMM YYYY'])
            ->assertOk()->assertJsonPath('data.date_format', 'DD MMM YYYY')->assertJsonPath('data.timezone', null);
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.organization.preferences.date_format', 'DD MMM YYYY')   // own
            ->assertJsonPath('data.organization.preferences.timezone', 'Asia/Dhaka')       // organization
            ->assertJsonPath('data.organization.preferences.number_format', 'comma_dot'); // default

        // Nobody else sees or gets them.
        $this->actAs($this->owner);
        $this->getJson($this->url())->assertJsonPath('data.organization.preferences.date_format', 'YYYY-MM-DD');
        $this->getJson(self::API.'/auth/preferences')->assertJsonPath('data.date_format', null);

        // Empty = as the organization again.
        $this->actAs($member);
        $this->putJson(self::API.'/auth/preferences', ['date_format' => null])->assertOk();
        $this->getJson($this->url())->assertJsonPath('data.organization.preferences.date_format', 'YYYY-MM-DD');
        $this->assertSame(1, UserPreference::query()->count());
    }

    public function test_preferences_accept_known_values_only_and_never_another_person(): void
    {
        $other = $this->user();
        $this->actAs($this->member());

        $this->putJson(self::API.'/auth/preferences', ['timezone' => 'Mars/Base', 'number_format' => 'x', 'water_unit' => 'kg'])
            ->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'number_format', 'water_unit']);
        $this->putJson(self::API.'/auth/preferences', ['language' => 'bn', 'user_id' => $other->id])->assertOk();
        $this->assertNull($other->preferences()->first());
    }

    public function test_reading_the_login_history_of_others_is_logged(): void
    {
        $admin = $this->user(UserRole::Admin);
        $person = $this->user();
        $this->actAs($admin);
        $views = fn () => DB::table('activity_logs')->where('action', 'login_history_viewed');

        $this->getJson(self::API."/login-history?user_id={$person->id}")->assertOk();
        $entry = $this->lastLog('login_history_viewed');
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertEquals(['filters' => ['user_id' => $person->id]], $entry->new_values);

        // The next page of the same list is the same look; another person is not.
        $this->getJson(self::API."/login-history?user_id={$person->id}&page=2")->assertOk();
        $this->assertSame(1, $views()->count());
        $this->getJson(self::API."/login-history?user_id={$admin->id}")->assertOk();
        $this->assertSame(2, $views()->count());

        // One's own history is not.
        $this->getJson(self::API.'/auth/login-history')->assertOk();
        $this->assertSame(2, $views()->count());
    }

    public function test_sessions_and_sign_ins_are_only_for_their_owner(): void
    {
        $other = $this->user();
        DB::table('login_histories')->insert(['user_id' => $other->id, 'email' => $other->email, 'successful' => true, 'ip_address' => '10.9.8.7', 'created_at' => now()]);
        $this->actAs($this->owner);

        $this->getJson(self::API."/auth/login-history?user_id={$other->id}")->assertOk()->assertJsonMissing(['ip_address' => '10.9.8.7']);
        $this->getJson(self::API."/login-history?user_id={$other->id}")->assertForbidden();
    }
}
