<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Logout, session regeneration/invalidation, cookie flags and CSRF, exercised
 * with real cookie round trips (no actingAs), as the browser does it.
 */
class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function sessionCookie(TestResponse $response): ?string
    {
        return $response->getCookie(config('session.cookie'))?->getValue();
    }

    /**
     * Starts the next request like a fresh browser request: no signed-in user
     * left in memory, no session data carried over from the previous request,
     * and only the given session cookie (if any) sent.
     */
    private function browser(?string $sessionId = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush(); // in-memory only; stored sessions stay
        $this->defaultCookies = [];

        // JSON test requests only send cookies with credentials, like fetch/axios.
        $request = $this->fromSpa()->withCredentials();

        return $sessionId === null ? $request : $request->withCookie(config('session.cookie'), $sessionId);
    }

    private function withSessionCookie(string $sessionId): static
    {
        return $this->browser($sessionId);
    }

    private function login(User $user, ?string $sessionId = null): TestResponse
    {
        $request = $this->browser($sessionId);

        return $request->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);
    }

    public function test_the_session_id_is_regenerated_on_login(): void
    {
        $user = User::factory()->create();
        $fixated = Str::random(40); // an ID an attacker planted before login

        $sessionId = $this->sessionCookie($this->login($user, $fixated)->assertOk());

        $this->assertNotNull($sessionId);
        $this->assertNotSame($fixated, $sessionId);
    }

    public function test_the_session_cookie_identifies_the_user_until_logout(): void
    {
        $user = User::factory()->create();
        $sessionId = $this->sessionCookie($this->login($user)->assertOk());

        $this->withSessionCookie($sessionId)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $logout = $this->withSessionCookie($sessionId)->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'You have been logged out.');

        // A new, anonymous session replaces the old one...
        $this->assertNotSame($sessionId, $this->sessionCookie($logout));

        // ...and the old cookie no longer authenticates.
        $this->withSessionCookie($sessionId)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_requires_authentication(): void
    {
        $this->fromSpa()->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_changing_the_password_signs_out_other_sessions(): void
    {
        $user = User::factory()->create();
        $laptop = $this->sessionCookie($this->login($user)->assertOk());
        $phone = $this->sessionCookie($this->login($user)->assertOk());

        $changed = $this->withSessionCookie($laptop)->putJson('/api/v1/auth/change-password', [
            'current_password' => UserFactory::PASSWORD,
            'password' => 'N3w-Str0ng-Passw0rd!',
            'password_confirmation' => 'N3w-Str0ng-Passw0rd!',
        ])->assertOk();

        $this->withSessionCookie($this->sessionCookie($changed) ?? $laptop)->getJson('/api/v1/auth/me')->assertOk();
        $this->withSessionCookie($phone)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_session_cookies_are_http_only_and_same_site(): void
    {
        $user = User::factory()->create();
        $cookie = $this->login($user)->assertOk()->getCookie(config('session.cookie'));

        $this->assertTrue($cookie->isHttpOnly(), 'JavaScript must not read the session cookie.');
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_the_csrf_cookie_endpoint_issues_a_readable_xsrf_token(): void
    {
        $cookie = $this->fromSpa()->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->getCookie('XSRF-TOKEN', decrypt: false);

        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isHttpOnly(), 'The SPA reads XSRF-TOKEN and echoes it as X-XSRF-TOKEN.');
    }

    public function test_state_changing_requests_without_a_csrf_token_are_rejected(): void
    {
        // Laravel skips CSRF checks in unit tests; enforce them for this test.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $user = User::factory()->create();

        $this->login($user)
            ->assertStatus(419)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Your session has expired or the security token is invalid. Refresh the page and try again.');

        $this->assertGuest();
    }
}
