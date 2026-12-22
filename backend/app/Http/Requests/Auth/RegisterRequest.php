<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Auth\Concerns\NormalizesProfileInput;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/auth/register
 *
 * Fields not listed here (role, status, email_verified_at, ...) are dropped
 * by validated(), so a client cannot register itself as an administrator.
 */
class RegisterRequest extends ApiRequest
{
    use NormalizesProfileInput;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', ...CommonRules::personName()],
            'email' => ['required', ...CommonRules::email(), Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', ...CommonRules::password()],
            'organization' => ['required', ...CommonRules::personName()],
            'department' => ['nullable', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'country' => ['required', ...CommonRules::countryCode()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email address already exists.',
            'country.*' => 'Select a valid country (ISO 3166-1 alpha-2 code, e.g. BD).',
        ];
    }
}
