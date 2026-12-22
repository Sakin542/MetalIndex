<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\Auth\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/register';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Researcher Name',
            'email' => 'researcher@example.com',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'organization' => 'Environmental Research Institute',
            'department' => 'Environmental Science',
            'country' => 'BD',
            ...$overrides,
        ];
    }

    public function test_a_researcher_can_register(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload(['email' => '  Researcher@Example.COM ', 'country' => 'bd']))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.authenticated', true)
            ->assertJsonPath('data.user.email', 'researcher@example.com')
            ->assertJsonPath('data.user.organization', 'Environmental Research Institute')
            ->assertJsonPath('data.user.department', 'Environmental Science')
            ->assertJsonPath('data.user.country', 'BD')
            ->assertJsonPath('data.user.role', 'researcher')
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $user = User::query()->sole();
        $this->assertTrue(Hash::check('StrongPassword123!', $user->password), 'Password must be stored hashed.');
        $this->assertNotSame('StrongPassword123!', $user->password);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_verification_email_is_sent_after_registration(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload())->assertCreated();

        Notification::assertSentTo(User::query()->sole(), VerifyEmailNotification::class);
    }

    public function test_clients_cannot_choose_their_role_or_status(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload([
            'role' => 'admin',
            'status' => 'active',
            'email_verified_at' => now()->toIso8601String(),
        ]))->assertCreated()->assertJsonPath('data.user.role', 'researcher');

        $user = User::query()->sole();
        // Only the default role, assigned through role_user.
        $this->assertSame(['researcher'], $user->roleSlugs()->all());
        $this->assertFalse($user->isAdmin());
        $this->assertNull($user->email_verified_at);
    }

    public function test_the_email_address_must_be_unique(): void
    {
        User::factory()->create(['email' => 'researcher@example.com']);

        $this->fromSpa()->postJson(self::URL, $this->payload(['email' => 'Researcher@example.com']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'An account with this email address already exists.');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_invalid_email_is_rejected(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload(['email' => 'not-an-email']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_a_weak_password_is_rejected(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload(['password' => 'password', 'password_confirmation' => 'password']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_password_confirmation_must_match(): void
    {
        $this->fromSpa()->postJson(self::URL, $this->payload(['password_confirmation' => 'DifferentPassword123!']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_required_fields_and_country_format_are_validated(): void
    {
        $this->fromSpa()->postJson(self::URL, ['country' => 'Bangladesh'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'organization', 'country'])
            ->assertJsonMissingValidationErrors('department');
    }

    public function test_registration_from_an_unknown_origin_is_refused(): void
    {
        // No SPA Origin/Referer: Sanctum starts no session, so there is nothing to sign in to.
        $this->postJson(self::URL, $this->payload())
            ->assertStatus(400)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('users', 0);
    }
}
