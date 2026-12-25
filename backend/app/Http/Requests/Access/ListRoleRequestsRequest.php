<?php

namespace App\Http\Requests\Access;

use App\Enums\RoleRequestStatus;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/role-requests?status= */
class ListRoleRequestsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return ['status' => ['sometimes', 'nullable', Rule::enum(RoleRequestStatus::class)]];
    }
}
