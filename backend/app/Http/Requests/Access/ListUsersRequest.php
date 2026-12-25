<?php

namespace App\Http\Requests\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Requests\ApiListRequest;
use App\Repositories\UserRepository;
use Illuminate\Validation\Rule;

/** GET /api/v1/users and /users/export ?search=&role=&status=&sort=&direction= */
class ListUsersRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', 'nullable', Rule::in(UserRole::assignableValues())],
            'status' => ['sometimes', 'nullable', Rule::enum(UserStatus::class)],
            'sort' => ['sometimes', 'nullable', Rule::in(UserRepository::SORTS)],
            'direction' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
