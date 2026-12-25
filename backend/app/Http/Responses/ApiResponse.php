<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Builds every JSON body the API returns, so all endpoints share one envelope:
 *
 *   success: { "success": true,  "message": "...", "data": ..., "meta"?: ..., "links"?: ... }
 *   error:   { "success": false, "message": "...", "code"?: "...", "errors"?: { field: [messages] } }
 */
final class ApiResponse
{
    public static function success(
        mixed $data = null,
        string $message = 'Request completed successfully',
        int $status = 200,
        array $meta = [],
    ): JsonResponse {
        $payload = ['success' => true, 'message' => $message];

        if ($data !== null) {
            $payload['data'] = self::resolve($data);
        }

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    public static function created(mixed $data, string $message = 'Resource created successfully'): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /**
     * A page of results transformed by the given API resource class.
     *
     * @param  class-string<JsonResource>  $resource
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        string $resource,
        string $message = 'Request completed successfully',
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $resource::collection($paginator->getCollection())->resolve(request()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors  Field => messages.
     * @param  array<string, mixed>  $headers
     */
    public static function error(
        string $message,
        int $status,
        ?array $errors = null,
        array $headers = [],
        mixed $data = null,
        ?string $code = null,
    ): JsonResponse {
        $payload = ['success' => false, 'message' => $message];

        if ($code !== null) {
            $payload['code'] = $code;
        }

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        if ($data !== null) {
            $payload['data'] = self::resolve($data);
        }

        return response()->json($payload, $status, $headers);
    }

    private static function resolve(mixed $data): mixed
    {
        return $data instanceof JsonResource ? $data->resolve(request()) : $data;
    }
}
