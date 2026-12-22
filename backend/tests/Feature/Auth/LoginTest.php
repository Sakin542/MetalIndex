<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/login';

    public function test_a_user_can_log_in(): void
    {
        $user = User::factory()->create(['email' => 'lab@example.org']);

        $this->fromSpa()->postJson(self::URL, ['email' => 'LAB@example.org', 'password' => UserFactory::PASSWORD])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email_verified', true)
            ->assertJsonMissingPath('data.user.password');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_invalid_credentials_get_one_generic_message(): void
    {
        User::factory()->create(['email' => 'lab@example.org']);

        $wrongPassword = $this->fromSpa()->postJson(self::URL, ['email' => 'lab@example.org', 'password' => 'Wrong-Password-1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $unknownEmail = $this->fromSpa()->postJson(self::URL, ['email' => 'nobody@example.org', 'password' => 'Wrong-Password-1'])
            ->assertUnprocessable();

        // The two failures are indistinguishable to the client.
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertGuest();
    }

    public function test_login_input_is_validated(): void
    {
        $this->fromSpa()->postJson(self::URL, ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_repeated_failures_are_rate_limited(): void
    {
        config(['metalindex.auth.login_max_attempts' => 3]);
        $user = User::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->fromSpa()->postJson(self::URL, ['email' => $user->email, 'password' => 'Wrong-Password-1'])->assertUnprocessable();
        }

        // Even the correct password is refused during the lockout.
        $this->fromSpa()->postJson(self::URL, ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false);

        $this->assertGuest();
    }

    public function test_suspended_accounts_cannot_log_in(): void
    {
        $user = User::factory()->suspended()->create();

        $this->fromSpa()->postJson(self::URL, ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertForbidden()
            ->assertJsonPath('message', 'This account has been suspended. Please contact your MetalIndex administrator.');

        $this->assertGuest();
    }

    public function test_unverified_accounts_can_log_in_when_the_policy_allows_it(): void
    {
        config(['metalindex.auth.require_verified_email_for_login' => false]);
        $user = User::factory()->unverified()->create();

        $this->fromSpa()->postJson(self::URL, ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.user.email_verified', false);
    }

    public function test_unverified_accounts_are_refused_when_the_policy_requires_verification(): void
    {
        config(['metalindex.auth.require_verified_email_for_login' => true]);
        $user = User::factory()->unverified()->create();

        $this->fromSpa()->postJson(self::URL, ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertForbidden()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }
}
