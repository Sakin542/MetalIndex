<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Services\Access\UserAccessService;
use App\Services\Auth\SessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the account status on every authenticated request, not only at login.
 *
 * Suspending or deactivating already deletes the user's sessions; this catches
 * anything left, e.g. a request in flight or a session driver other than
 * "database". The session ends and the answer is 401 with the reason.
 */
class EnsureAccountIsActive
{
    public function __construct(
        private readonly UserAccessService $access,
        private readonly SessionService $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $this->access->liftSuspensionIfEnded($user)->isBlocked()) {
            $message = $user->blockedMessage();

            Auth::guard('web')->logoutCurrentDevice();
            $this->sessions->invalidate($request);

            return ApiResponse::error($message, 401);
        }

        return $next($request);
    }
}
