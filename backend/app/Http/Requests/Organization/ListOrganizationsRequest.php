<?php

namespace App\Http\Requests\Organization;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/organizations?search=&type=&status=&owner=missing */
class ListOrganizationsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'nullable', Rule::enum(OrganizationType::class)],
            'status' => ['sometimes', 'nullable', Rule::enum(OrganizationStatus::class)],
            'owner' => ['sometimes', 'nullable', Rule::in(['missing'])],
        ];
    }
}
