<?php

use App\Exceptions\ApiException;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureValidJsonPayload;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // CORS (HandleCors) is already part of the global middleware stack
        // and reads config/cors.php.

        // Sanctum SPA authentication: requests from SANCTUM_STATEFUL_DOMAINS get
        // cookies, a session and CSRF protection (XSRF-TOKEN cookie / X-XSRF-TOKEN header).
        $middleware->statefulApi();

        $middleware->api(
            prepend: [
                ForceJsonResponse::class,
                EnsureValidJsonPayload::class,
            ],
            append: [
                SecurityHeaders::class,
            ],
        );

        $middleware->alias(['active' => EnsureAccountIsActive::class, 'tenant' => ResolveOrganization::class]);

        // Signed in, not blocked, verified, then the organization, and only then the records in the address.
        foreach ([EnsureAccountIsActive::class, EnsureEmailIsVerified::class, ResolveOrganization::class] as $check) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $check);
        }

        // Rate limit every API route with the "api" limiter (AppServiceProvider).
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected business errors are not worth a log entry.
        $exceptions->dontReport([ApiException::class]);

        $isApi = fn (Request $request): bool => $request->is('api', 'api/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $isApi($request) || $request->expectsJson()
        );

        // Every exception on an API route becomes the standard JSON error envelope.
        $exceptions->render(
            fn (Throwable $e, Request $request) => $isApi($request)
                ? app(ApiExceptionRenderer::class)->render($e)
                : null
        );
    })->create();
