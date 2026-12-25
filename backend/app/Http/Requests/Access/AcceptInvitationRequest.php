<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Auth\Concerns\NormalizesProfileInput;
use App\Support\CommonRules;

/**
 * POST /api/v1/auth/invitations/accept (public)
 *
 * Email address and role come from the invitation, never from the request.
 */
class AcceptInvitationRequest extends ApiRequest
{
    use NormalizesProfileInput;

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:64'],
            'name' => ['required', ...CommonRules::personName()],
            'password' => ['required', 'confirmed', ...CommonRules::password()],
            'organization' => ['required', ...CommonRules::personName()],
            'department' => ['nullable', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'country' => ['required', ...CommonRules::countryCode()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['country.*' => 'Select a valid country (ISO 3166-1 alpha-2 code, e.g. BD).'];
    }
}
