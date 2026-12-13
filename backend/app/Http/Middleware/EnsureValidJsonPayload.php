<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Rejects malformed JSON bodies with 400 Bad Request.
 *
 * Without this, Laravel silently treats an unparseable body as empty input,
 * and the client gets confusing "field is required" validation errors.
 */
class EnsureValidJsonPayload
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isJson() && trim($request->getContent()) !== '') {
            json_decode($request->getContent());

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new BadRequestHttpException('The request body contains malformed JSON.');
            }
        }

        return $next($request);
    }
}
