<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;
use App\Support\Access\PermissionCatalogue;
use Illuminate\Validation\Rule;

/** PUT /api/v1/roles/{role}/permissions (full list) and POST /api/v1/roles/{role}/reset */
class UpdateRolePermissionsRequest extends ApiRequest
{
    use ConfirmsPassword;

    public function rules(): array
    {
        return [
            ...($this->routeIs('api.v1.roles.permissions.update') ? [
                'permissions' => ['present', 'array', 'list', 'max:500'],
                'permissions.*' => ['string', 'distinct', Rule::in(PermissionCatalogue::slugs())],
                'loaded_permissions' => ['sometimes', 'array', 'list', 'max:500'],
                'loaded_permissions.*' => ['string'],
            ] : []),
            'reason' => ['nullable', 'string', 'max:500'],
            'current_password' => $this->passwordRules(),
        ];
    }
}
