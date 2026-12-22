<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registration, login, logout and account self-service for the SPA.
 *
 * Authentication is session based (Laravel Sanctum, first-party SPA mode):
 * the browser holds an HttpOnly session cookie and sends the XSRF token; no
 * API token is ever handed to JavaScript.
 */
class AuthService
{
    /** Same message for unknown email and wrong password: never reveal which one. */
    public const INVALID_CREDENTIALS = 'These credentials do not match our records.';

    public function __construct(private readonly SessionService $sessions) {}

    /**
     * Creates the account with the default role and sends the verification email.
     * The new user is signed in unless the login policy requires a verified email.
     */
    public function register(Request $request, array $data): User
    {
        $this->ensureSession($request);

        // Roles, status and organization membership are not in $data (RegisterRequest
        // drops them) and are not mass assignable. Every self-registered account
        // gets the default role only; administrators grant anything else.
        $user = DB::transaction(function () use ($data) {
            $user = User::create($data);
            $user->assignRole(UserRole::default());

            return $user;
        });

        $this->dispatchSafely(fn () => event(new Registered($user)));

        if (! config('metalindex.auth.require_verified_email_for_login')) {
            $this->guard()->login($user);
            $this->sessions->regenerate($request);
        }

        return $user;
    }

    public function login(Request $request, string $email, string $password, bool $remember = false): User
    {
        $this->ensureSession($request);

        $key = $this->throttleKey($request, $email);
        $maxAttempts = config('metalindex.auth.login_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ApiException::tooManyRequests(
                "Too many login attempts. Please try again in {$seconds} seconds.",
                $seconds,
            );
        }

        $user = User::query()->where('email', $email)->first();

        // Hash a dummy value for unknown emails too, so response time does not
        // reveal whether an account exists.
        $valid = $user !== null
            ? Hash::check($password, $user->getAuthPassword())
            : Hash::check($password, $this->dummyHash()) && false;

        if (! $valid) {
            RateLimiter::hit($key, config('metalindex.auth.login_decay_seconds'));

            throw ValidationException::withMessages(['email' => [self::INVALID_CREDENTIALS]]);
        }

        RateLimiter::clear($key);

        if (! $user->isActive()) {
            throw ApiException::forbidden('This account has been suspended. Please contact your MetalIndex administrator.');
        }

        if (config('metalindex.auth.require_verified_email_for_login') && ! $user->hasVerifiedEmail()) {
            throw new ApiException(
                'Please verify your email address before logging in. Check your inbox for the verification link.',
                403,
                ['email' => ['This email address has not been verified yet.']],
            );
        }

        if (Hash::needsRehash($user->getAuthPassword())) {
            $user->forceFill(['password' => $password]);
        }

        $this->guard()->login($user, $remember);
        $this->sessions->regenerate($request);

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    public function logout(Request $request): void
    {
        $this->guard()->logout();
        $this->sessions->invalidate($request);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->fill($data)->save();

        return $user->refresh();
    }

    /**
     * Sets a new password, keeps this session signed in (with a new ID) and
     * signs every other session of the user out.
     */
    public function changePassword(Request $request, User $user, string $password): void
    {
        $user->forceFill(['password' => $password])->save();

        $this->sessions->regenerate($request);
        $this->sessions->endOtherSessions($user, $request->hasSession() ? $request->session()->getId() : null);

        $this->dispatchSafely(fn () => $user->notify(new PasswordChangedNotification));
    }

    private function guard(): StatefulGuard
    {
        return Auth::guard('web');
    }

    /**
     * Cookie authentication needs a session, which Sanctum starts only for
     * requests from a stateful (first-party) origin, see SANCTUM_STATEFUL_DOMAINS.
     */
    private function ensureSession(Request $request): void
    {
        if (! $request->hasSession()) {
            throw new ApiException(
                'Authentication requests must come from the MetalIndex web application. '
                .'Send the Origin or Referer header of a configured frontend domain and fetch /sanctum/csrf-cookie first.',
                400,
            );
        }
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'login:'.sha1(mb_strtolower($email).'|'.$request->ip());
    }

    private function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('metalindex-timing-equaliser');
    }

    /**
     * Emails must not break the request that triggered them (the account is
     * already saved); failures are logged and the user can ask for a resend.
     */
    private function dispatchSafely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
