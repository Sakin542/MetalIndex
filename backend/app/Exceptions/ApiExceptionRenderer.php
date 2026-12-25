<?php

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Converts any exception thrown while serving an API request into the
 * standard JSON error envelope.
 *
 * Messages are chosen here, not copied from the exception, for anything that
 * could reveal internals (SQL, credentials, file paths, stack traces). Debug
 * details are attached only when APP_DEBUG is on outside production.
 * Logging is unaffected: Laravel still reports the exception as usual.
 */
final class ApiExceptionRenderer
{
    /** MySQL/MariaDB driver error codes that mean "cannot reach / log in to the database". */
    private const CONNECTION_ERROR_CODES = [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013];

    public function render(Throwable $e): Response
    {
        // Already a fully-formed response (e.g. thrown by a FormRequest override).
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        // Laravel converts ModelNotFoundException into a generic NotFoundHttpException
        // before render callbacks run; unwrap it to name the missing resource.
        if ($e instanceof HttpExceptionInterface && $e->getPrevious() instanceof ModelNotFoundException) {
            $e = $e->getPrevious();
        }

        $response = match (true) {
            $e instanceof ApiException => ApiResponse::error($e->getMessage(), $e->status(), $e->errors(), $e->headers(), code: $e->errorCode()),

            // Messages are written for clients (no internals).
            $e instanceof ImmutableRecordException => ApiResponse::error($e->getMessage(), 409),

            $e instanceof ValidationException => ApiResponse::error('Validation failed', $e->status, $e->errors()),

            $e instanceof AuthenticationException => ApiResponse::error('Unauthenticated. Please log in to continue.', 401),

            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => ApiResponse::error(
                $e->getMessage() !== '' ? $e->getMessage() : 'You are not authorized to perform this action.',
                403,
            ),

            $e instanceof ModelNotFoundException => ApiResponse::error(
                Str::headline(class_basename($e->getModel())).' not found.',
                404,
            ),

            $e instanceof QueryException,
            $e instanceof PDOException => $this->databaseError($e),

            $e instanceof HttpExceptionInterface => $this->httpError($e),

            default => ApiResponse::error('An unexpected server error occurred. Please try again later.', 500),
        };

        return $this->withDebugDetails($response, $e);
    }

    private function databaseError(QueryException|PDOException $e): JsonResponse
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? (is_int($e->getCode()) ? $e->getCode() : 0));
        $text = $e->getMessage();

        // Unique key violation: MySQL 1062, SQLite "UNIQUE constraint failed", PostgreSQL 23505.
        if ($driverCode === 1062 || $sqlState === '23505' || str_contains($text, 'UNIQUE constraint failed')) {
            return ApiResponse::error('A record with the same unique values already exists.', 409);
        }

        // Foreign key violation: MySQL 1451/1452, SQLite message, PostgreSQL 23503.
        if (in_array($driverCode, [1451, 1452], true) || $sqlState === '23503'
            || str_contains($text, 'FOREIGN KEY constraint failed')) {
            return ApiResponse::error('The operation conflicts with related records.', 409);
        }

        if (in_array($driverCode, self::CONNECTION_ERROR_CODES, true)
            || str_contains($text, 'could not find driver')) {
            return ApiResponse::error('The database service is currently unavailable. Please try again later.', 503);
        }

        return ApiResponse::error('A database error occurred while processing the request.', 500);
    }

    private function httpError(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();

        $message = match (true) {
            $status === 404 => 'The requested endpoint was not found.',
            $status === 405 => 'This HTTP method is not supported for the requested endpoint.',
            // CSRF token missing or mismatched (Sanctum SPA requests), usually an expired session.
            $status === 419 => 'Your session has expired or the security token is invalid. Refresh the page and try again.',
            $status === 429 => 'Too many requests. Please slow down and try again shortly.',
            $status === 503 => 'The service is temporarily unavailable. Please try again later.',
            $status >= 500 => 'An unexpected server error occurred. Please try again later.',
            $e->getMessage() !== '' => $e->getMessage(),
            default => Response::$statusTexts[$status] ?? 'The request could not be processed.',
        };

        return ApiResponse::error($message, $status, null, $e->getHeaders());
    }

    /**
     * Adds exception details for developers. Never active in production,
     * even if APP_DEBUG was switched on there by mistake.
     */
    private function withDebugDetails(Response $response, Throwable $e): Response
    {
        $debug = config('app.debug') && ! app()->isProduction();

        if (! $debug || ! $response instanceof JsonResponse) {
            return $response;
        }

        $expected = $e instanceof ApiException
            || $e instanceof ImmutableRecordException
            || $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);

        if ($expected) {
            return $response;
        }

        $data = $response->getData(true);
        $data['debug'] = [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => collect($e->getTrace())
                ->take(15)
                ->map(fn (array $frame) => ($frame['file'] ?? '[internal]').':'.($frame['line'] ?? '?'))
                ->all(),
        ];

        return $response->setData($data);
    }
}
