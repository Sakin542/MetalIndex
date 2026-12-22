<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use App\Notifications\Auth\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Fresh-Str0ng-Passw0rd!';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function reset(User $user, string $token, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
            ...$overrides,
        ]);
    }

    public function test_a_reset_link_is_emailed_to_existing_accounts(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => strtoupper($user->email)])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for this email address, a password reset link has been sent to it.');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_starts_with($url, 'http://localhost:5173/reset-password?token=')
                && str_contains($url, 'email='.rawurlencode($user->email));
        });
    }

    public function test_unknown_emails_get_the_same_answer(): void
    {
        $known = User::factory()->create();

        $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => $known->email])->assertOk();
        $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.org'])->assertOk();

        $this->assertSame($a->json(), $b->json());
    }

    public function test_forgot_password_validates_and_is_rate_limited(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nope'])->assertUnprocessable();

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => "user{$i}@example.org"])->assertOk();
        }

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'last@example.org'])->assertStatus(429);
    }

    public function test_a_valid_token_resets_the_password_once(): void
    {
        $user = User::factory()->unverified()->create();
        $token = Password::broker()->createToken($user);

        $this->reset($user, $token)
            ->assertOk()
            ->assertJsonPath('message', 'Your password has been reset. You can now log in with your new password.');

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertTrue($user->hasVerifiedEmail(), 'Receiving the reset email proves ownership of the address.');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        Notification::assertSentTo($user, PasswordChangedNotification::class);

        // The token is single-use.
        $this->reset($user, $token, ['password' => 'Another-Passw0rd!!', 'password_confirmation' => 'Another-Passw0rd!!'])
            ->assertUnprocessable();
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create();
        Password::broker()->createToken($user);

        $this->reset($user, 'not-the-token')
            ->assertUnprocessable()
            ->assertJsonPath('errors.token.0', 'This password reset link is invalid or has expired. Please request a new one.');

        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $user->fresh()->password));
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->reset($user, $token)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $user->fresh()->password));
    }

    public function test_a_token_only_works_for_its_own_email_address(): void
    {
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $token = Password::broker()->createToken($owner);

        $this->reset($victim, $token)->assertUnprocessable();
        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $victim->fresh()->password));
    }

    public function test_the_new_password_must_be_strong_and_confirmed(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->reset($user, $token, ['password' => 'weak', 'password_confirmation' => 'weak'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->reset($user, $token, ['password_confirmation' => 'Mismatch-Passw0rd!'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_user_can_log_in_with_the_new_password(): void
    {
        $user = User::factory()->create();
        $this->reset($user, Password::broker()->createToken($user))->assertOk();

        $this->fromSpa()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertUnprocessable();
        $this->fromSpa()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])
            ->assertOk();
    }
}
