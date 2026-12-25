<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/invitations?search=&status= */
class ListInvitationsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(['pending', 'accepted', 'expired', 'cancelled'])],
        ];
    }
}
