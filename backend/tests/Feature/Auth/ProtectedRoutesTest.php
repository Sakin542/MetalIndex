<?php

namespace Tests\Feature\Auth;

use App\Models\OrganizationMember;
use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use Database\Factories\UserFactory;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Metals\MetalPayload;
use Tests\TestCase;

class ProtectedRoutesTest extends TestCase
{
    use MetalPayload, RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function authenticatedEndpoints(): array
    {
        return [
            'me' => ['GET', '/api/v1/auth/me'],
            'logout' => ['POST', '/api/v1/auth/logout'],
            'profile' => ['PUT', '/api/v1/auth/profile'],
            'change password' => ['PUT', '/api/v1/auth/change-password'],
            'resend verification' => ['POST', '/api/v1/auth/email/verification-notification'],
            'projects' => ['GET', '/api/v1/projects'],
            'sampling sites' => ['GET', '/api/v1/sites'],
            'samples' => ['POST', '/api/v1/samples/bulk'],
            'laboratories' => ['GET', '/api/v1/laboratories'],
            'measurements' => ['GET', '/api/v1/measurements/42'],
            'analyses' => ['GET', '/api/v1/analyses'],
            'reports' => ['GET', '/api/v1/reports'],
            'create metal' => ['POST', '/api/v1/metals'],
            'delete metal' => ['DELETE', '/api/v1/metals/1'],
        ];
    }

    #[DataProvider('authenticatedEndpoints')]
    public function test_guests_receive_401(string $method, string $uri): void
    {
        $this->json($method, $uri)
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => 'Unauthenticated. Please log in to continue.']);
    }

    public function test_the_current_user_is_returned_without_secrets(): void
    {
        $user = User::factory()->create(['affiliation' => 'River Lab', 'department' => null, 'country' => 'NP']);

        $this->actingAs($user)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.organization', 'River Lab')
            ->assertJsonPath('data.user.department', null)
            ->assertJsonPath('data.user.country', 'NP')
            ->assertJsonPath('data.user.role', 'researcher')
            ->assertJsonPath('data.user.role_label', 'Researcher')
            ->assertJsonPath('data.user.email_verified', true)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');
    }

    public function test_verified_users_reach_research_modules(): void
    {
        $this->seed(PermissionSeeder::class);
        $member = OrganizationMember::factory()->create();

        $this->actingAs(User::query()->findOrFail($member->user_id))
            ->getJson('/api/v1/projects', ['X-Organization-Id' => $member->organization_id])
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_research_modules_require_a_verified_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->getJson('/api/v1/samples')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your email address is not verified.');
    }

    public function test_only_administrators_may_change_reference_data(): void
    {
        $payload = self::antimony();

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/metals', $payload)
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->postJson('/api/v1/metals', $payload)
            ->assertForbidden();

        $this->assertDatabaseCount('heavy_metals', 0);

        $this->actingAsAdmin();
        $this->postJson('/api/v1/metals', $payload)->assertCreated();
    }

    public function test_reference_data_stays_publicly_readable(): void
    {
        $this->getJson('/api/v1/metals')->assertOk();
        $this->getJson('/api/v1/standards')->assertOk();
    }

    public function test_users_can_update_their_profile_but_not_their_role(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/auth/profile', [
            'name' => '  Dr.  Ayesha Rahman ',
            'organization' => 'Dhaka University',
            'department' => '',
            'country' => 'bd',
            'role' => 'admin',
            'email' => 'attacker@example.org',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Dr. Ayesha Rahman')
            ->assertJsonPath('data.user.department', null)
            ->assertJsonPath('data.user.country', 'BD')
            ->assertJsonPath('data.user.role', 'researcher')
            ->assertJsonPath('data.user.email', $user->email);
    }

    public function test_profile_input_is_validated(): void
    {
        $this->actingAs(User::factory()->create())
            ->putJson('/api/v1/auth/profile', ['name' => '', 'organization' => '<script>', 'country' => 'BGD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'organization', 'country']);
    }

    public function test_users_can_change_their_password(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/auth/change-password', [
            'current_password' => UserFactory::PASSWORD,
            'password' => 'N3w-Str0ng-Passw0rd!',
            'password_confirmation' => 'N3w-Str0ng-Passw0rd!',
        ])->assertOk();

        $this->assertTrue(Hash::check('N3w-Str0ng-Passw0rd!', $user->fresh()->password));
        Notification::assertSentTo($user, PasswordChangedNotification::class);
    }

    public function test_changing_the_password_requires_the_current_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/auth/change-password', [
            'current_password' => 'Not-The-Password-1',
            'password' => 'N3w-Str0ng-Passw0rd!',
            'password_confirmation' => 'N3w-Str0ng-Passw0rd!',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');

        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $user->fresh()->password));
    }
}
