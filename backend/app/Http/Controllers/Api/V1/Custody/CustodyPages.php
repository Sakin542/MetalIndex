<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** What the answers of the custody pages have in common. */
abstract class CustodyPages extends ResearchController
{
    /** Made by the browser for each action, so that pressing twice is done once. */
    protected const KEY = ['request_key' => ['required', 'uuid']];

    /** @return array<string, list<mixed>> */
    protected static function signature(): array
    {
        return [
            'signature' => ['required', 'array'], 'signature.printed_name' => ['required', 'string', 'max:150'], 'signature.method' => ['required', Rule::in(['drawn', 'typed'])],
            'signature.image' => ['nullable', 'required_if:signature.method,drawn', 'string', 'max:700000'], 'signature.consent' => ['required', 'accepted'],
        ];
    }

    /** With the time of the server: pages show how old the answer is. @param  array<string, mixed>  $meta */
    protected function answer(mixed $data, string $message = 'Request completed successfully', array $meta = []): JsonResponse
    {
        return ApiResponse::success($data, $message, meta: [...$meta, 'server_time' => now()->toIso8601String()]);
    }

    /** @return array<string, mixed> */
    protected static function page(?LengthAwarePaginator $page): array
    {
        return $page === null ? [] : ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()];
    }
}
