<?php

namespace App\Http\Requests\Access;

use App\Enums\UserRole;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/auth/role-requests */
class StoreRoleRequestRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            // RoleRequestService also checks that it is above the current role.
            'role' => ['required', 'string', Rule::in(array_column(UserRole::Viewer->requestable(), 'value'))],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['role.in' => 'You cannot request this role.'];
    }

    public function role(): UserRole
    {
        return UserRole::from($this->validated('role'));
    }
}
