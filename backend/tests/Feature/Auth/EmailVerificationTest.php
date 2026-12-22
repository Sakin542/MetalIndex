<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\Auth\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** The API path a verification link leads to, as the React page calls it. */
    private function verificationPath(User $user, ?\DateTimeInterface $expires = null, ?string $email = null): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.verification.verify',
            $expires ?? now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($email ?? $user->email)],
            absolute: false,
        );
    }

    public function test_the_email_link_opens_the_frontend_and_verifies_the_address(): void
    {
        Notification::fake();
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        $link = null;
        Notification::assertSentTo($user, VerifyEmailNotification::class, function (VerifyEmailNotification $n) use ($user, &$link) {
            $link = $n->toMail($user)->actionUrl;

            return true;
        });

        $this->assertStringStartsWith('http://localhost:5173/verify-email?', $link);
        parse_str(parse_url($link, PHP_URL_QUERY), $q);

        // Exactly what the frontend sends to the API.
        $this->getJson("/api/v1/auth/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}")
            ->assertOk()
            ->assertJsonPath('message', 'Your email address has been verified.')
            ->assertJsonPath('data.already_verified', false);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Event::assertDispatched(Verified::class);
    }

    public function test_a_second_click_reports_the_address_as_already_verified(): void
    {
        $user = User::factory()->create();

        $this->getJson($this->verificationPath($user))
            ->assertOk()
            ->assertJsonPath('data.already_verified', true);
    }

    public function test_a_tampered_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        // Signature from one user, ID of another.
        $path = str_replace("/verify/{$user->id}/", "/verify/{$other->id}/", $this->verificationPath($user));

        $this->getJson($path)
            ->assertForbidden()
            ->assertJsonPath('message', 'This verification link is invalid. Request a new verification email.');

        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_for_a_different_email_address_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->getJson($this->verificationPath($user, email: 'old-address@example.org'))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->getJson($this->verificationPath($user, now()->subMinute()))
            ->assertForbidden()
            ->assertJsonPath('message', 'This verification link has expired. Log in and request a new verification email.');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_without_a_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->getJson("/api/v1/auth/email/verify/{$user->id}/".sha1($user->email))->assertForbidden();
    }

    public function test_the_verification_email_can_be_resent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('data.already_verified', false);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_no_email_is_resent_to_a_verified_address(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('data.already_verified', true);

        Notification::assertNothingSent();
    }

    public function test_resending_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')->assertOk();
        }

        $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')->assertStatus(429);
    }

    public function test_the_email_uses_the_metalindex_branding(): void
    {
        $user = User::factory()->unverified()->create();

        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();

        // Approved "Field Report" design.
        $this->assertStringContainsString('Verify my email', $html);
        $this->assertStringContainsString('Hello, '.strtok($user->name, ' ').'!', $html);
        $this->assertStringContainsString('#013847', $html, 'Dark teal button and footer');
        $this->assertStringContainsString('#4a862c', $html, 'Olive-green accents');
        $this->assertStringContainsString('Calculate HPI, PLI, Igeo', $html);
    }
}
