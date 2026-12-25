<?php

namespace App\Http\Requests\Organization;

use App\Enums\ActiveStatus;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/organizations/{organization}/departments|teams?search=&status= (teams also &department=&mine=1) */
class ListGroupsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::enum(ActiveStatus::class)],
            ...($this->routeIs('api.v1.organizations.teams.index') ? [
                'department' => ['sometimes', 'nullable', 'integer', 'min:1'],
                'mine' => ['sometimes', 'nullable', 'boolean'],
            ] : []),
        ];
    }
}
