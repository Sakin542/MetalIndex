<?php

namespace App\Http\Requests\Access\Concerns;

/** Asks for the signed-in user's password again before a sensitive change. */
trait ConfirmsPassword
{
    /** @return list<mixed> */
    protected function passwordRules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'current_password:web'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to confirm this change.',
            'current_password.current_password' => 'The current password is incorrect.',
        ];
    }
}
