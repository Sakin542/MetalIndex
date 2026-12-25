<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/login-history (all users) and /auth/login-history (own) */
class ListLoginHistoryRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'user' => ['sometimes', 'nullable', 'string', 'max:100'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'result' => ['sometimes', 'nullable', Rule::in(['success', 'failed'])],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
