<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Temporary guard for write endpoints until authentication exists.
 *
 * Writes pass only when API_OPEN_WRITES=true (local development). In STEP 04
 * this middleware is replaced by `auth:sanctum` plus role-based permissions.
 */
class EnsureWritesAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('metalindex.api.open_writes')) {
            throw new AuthorizationException('Write access is disabled until authentication is enabled for this API.');
        }

        return $next($request);
    }
}
