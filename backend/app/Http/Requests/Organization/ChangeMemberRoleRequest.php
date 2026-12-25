<?php

namespace App\Http\Requests\Organization;

use App\Enums\OrganizationRole;
use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** PUT /api/v1/organizations/{organization}/members/{member}/role. Appointing an Owner needs the password. */
class ChangeMemberRoleRequest extends ApiRequest
{
    use ConfirmsPassword;

    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::enum(OrganizationRole::class)],
            'current_password' => $this->passwordRules($this->input('role') === OrganizationRole::Owner->value),
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->validated('role'));
    }
}
