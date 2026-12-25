<?php

namespace App\Http\Requests\Access;

use App\Enums\UserRole;
use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/** POST /api/v1/invitations. Inviting an administrator needs the current password. */
class StoreInvitationRequest extends ApiRequest
{
    use ConfirmsPassword;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', ...CommonRules::email()],
            'role' => ['required', 'string', Rule::in(UserRole::assignableValues())],
            'current_password' => $this->passwordRules($this->input('role') === UserRole::Admin->value),
        ];
    }

    public function role(): UserRole
    {
        return UserRole::from($this->validated('role'));
    }
}
