<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiListRequest;

/** GET /api/v1/activity-logs and /activity-logs/export */
class ListActivityLogsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            // Name or email of the person who acted.
            'user' => ['sometimes', 'nullable', 'string', 'max:100'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            // Entries about this user, whoever made the change.
            'subject_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'action' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
