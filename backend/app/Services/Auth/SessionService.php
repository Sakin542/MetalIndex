<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\DeviceName;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Server-side session housekeeping around authentication events.
 */
class SessionService
{
    /**
     * New session ID and CSRF token after login or a password change:
     * prevents session fixation.
     *
     * The guard's login() also stores a fingerprint of the password hash in the
     * session; Sanctum's AuthenticateSession middleware signs a session out as
     * soon as that fingerprint no longer matches, i.e. after a password change.
     */
    public function regenerate(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Destroys the current session and issues a fresh CSRF token (logout).
     */
    public function invalidate(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Deletes the user's stored sessions except $keepSessionId (password change
     * or reset), so other browsers are signed out immediately.
     *
     * Only the database driver can be queried by user; with other drivers,
     * Sanctum's AuthenticateSession middleware still signs those sessions out
     * on their next request because the stored password hash no longer matches.
     */
    public function endOtherSessions(User $user, ?string $keepSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $this->table()
            ->where('user_id', $user->getKey())
            ->when($keepSessionId, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }

    /**
     * Takes away every way back in without the password: sessions, "remember me"
     * cookies, password-reset links and a waiting email change. Used for suspension, deactivation and
     * forced logout.
     */
    public function revokeAccess(User $user): void
    {
        $this->endOtherSessions($user);
        $user->forceFill(['pending_email' => null]);
        $this->rotateRememberToken($user);

        DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
    }

    /**
     * The user's signed-in devices, most recent first. The session ID is a
     * credential, so clients only ever see a keyed hash of it.
     *
     * @return list<array<string, mixed>>
     */
    public function devices(User $user, ?string $currentSessionId): array
    {
        $this->requireDatabaseSessions();

        return $this->table()
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session) => [
                'id' => $this->publicId($session->id),
                'device' => DeviceName::from($session->user_agent),
                'ip_address' => $session->ip_address,
                'last_active_at' => Carbon::createFromTimestamp($session->last_activity, config('app.timezone'))->toIso8601String(),
                'is_current' => $session->id === $currentSessionId,
            ])
            ->all();
    }

    /** Signs one other device out. */
    public function endDevice(Request $request, User $user, string $publicId): void
    {
        $this->requireDatabaseSessions();

        $id = $this->table()->where('user_id', $user->getKey())->pluck('id')
            ->first(fn (string $id) => hash_equals($this->publicId($id), $publicId));

        if ($id === null) {
            throw new ApiException('This device is already signed out.', 404);
        }

        if ($id === $request->session()->getId()) {
            throw ApiException::unprocessable('This is the device you are using. Log out instead.');
        }

        $this->table()->where('id', $id)->delete();
        $this->dropRememberCookies($request, $user);
    }

    /** Ends one session of a person, known by its publicId(), whoever asks for it. */
    public function endSession(User $user, string $publicId): void
    {
        $this->requireDatabaseSessions();
        $ids = $this->table()->where('user_id', $user->getKey())->pluck('id')->filter(fn (string $id) => hash_equals($this->publicId($id), $publicId));
        $this->table()->whereIn('id', $ids)->delete();
        $this->rotateRememberToken($user);
    }

    /** Signs every device out except the one making the request. */
    public function endOtherDevices(Request $request, User $user): void
    {
        $this->requireDatabaseSessions();
        $this->dropRememberCookies($request, $user);
        $this->endOtherSessions($user, $request->session()->getId());
    }

    /**
     * Without database sessions other devices cannot be found or signed out.
     * Say so instead of pretending it worked.
     */
    public function requireDatabaseSessions(): void
    {
        if (config('session.driver') !== 'database') {
            throw new ApiException('Managing devices needs SESSION_DRIVER=database.', 503);
        }
    }

    /**
     * A device with a "remember me" cookie would silently sign in again, so the
     * token changes for all of them; this browser gets a new cookie if it had one.
     */
    public function dropRememberCookies(Request $request, User $user): void
    {
        $this->rotateRememberToken($user);

        $guard = Auth::guard('web');
        if ($request->cookies->has($guard->getRecallerName())) {
            $guard->login($user, true);
        }
    }

    private function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    public function publicId(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    private function table(): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }
}
