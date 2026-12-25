<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/** POST /api/v1/auth/email */
class ChangeEmailRequest extends ApiRequest
{
    use ConfirmsPassword { messages as passwordMessages; }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', ...CommonRules::email(), Rule::notIn([$this->user()->email]), Rule::unique('users', 'email')],
            'current_password' => $this->passwordRules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->passwordMessages(),
            'email.not_in' => 'This is already your email address.',
            'email.unique' => 'An account with this email address already exists.',
        ];
    }
}
