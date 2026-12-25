<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Auth\Concerns\NormalizesProfileInput;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/auth/register
 *
 * Fields not listed here (role, status, email_verified_at, ...) are dropped
 * by validated(), so a client cannot register itself as an administrator.
 * requested_role grants nothing: it only opens a role request for the administrators.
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
            'requested_role' => ['nullable', 'string', Rule::in(array_column([UserRole::default(), ...UserRole::default()->requestable()], 'value'))],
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
            'requested_role.*' => 'Choose one of the listed roles.',
        ];
    }

    /** The role the visitor asks for, or null when the default role is enough. */
    public function requestedRole(): ?UserRole
    {
        $role = UserRole::tryFrom((string) $this->validated('requested_role'));

        return $role === UserRole::default() ? null : $role;
    }
}
