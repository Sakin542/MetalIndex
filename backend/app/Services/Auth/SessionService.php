<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($keepSessionId, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }
}
