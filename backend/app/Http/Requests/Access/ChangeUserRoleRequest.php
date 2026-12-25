<?php

namespace App\Http\Requests\Access;

use App\Enums\UserRole;
use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** PUT /api/v1/users/{user}/role. Giving or taking the Admin role needs the current password. */
class ChangeUserRoleRequest extends ApiRequest
{
    use ConfirmsPassword;

    public function rules(): array
    {
        $aboutAdmin = $this->route('user')->isAdmin() || $this->input('role') === UserRole::Admin->value;

        return [
            'role' => ['required', 'string', Rule::in(UserRole::assignableValues())],
            'reason' => ['nullable', 'string', 'max:500'],
            'current_password' => $this->passwordRules($aboutAdmin),
        ];
    }

    public function role(): UserRole
    {
        return UserRole::from($this->validated('role'));
    }
}
