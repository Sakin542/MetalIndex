<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Auth\Concerns\NormalizesProfileInput;
use App\Rules\Orcid;
use App\Support\CommonRules;

/**
 * PUT /api/v1/auth/profile and PUT /api/v1/users/{user}
 *
 * The email address, role and status
 * are not editable here.
 */
class UpdateProfileRequest extends ApiRequest
{
    use NormalizesProfileInput;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', ...CommonRules::personName()],
            'organization' => ['required', ...CommonRules::personName()],
            'department' => ['nullable', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'country' => ['required', ...CommonRules::countryCode()],
            'research_field' => ['nullable', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'orcid' => ['nullable', new Orcid],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'country.*' => 'Select a valid country (ISO 3166-1 alpha-2 code, e.g. BD).',
        ];
    }
}
