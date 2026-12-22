<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;

/** POST /api/v1/auth/reset-password */
class ResetPasswordRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', ...CommonRules::password()],
        ];
    }
}
