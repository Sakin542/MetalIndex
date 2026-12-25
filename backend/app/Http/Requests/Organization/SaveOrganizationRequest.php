<?php

namespace App\Http\Requests\Organization;

use App\Enums\OrganizationType;
use App\Http\Requests\ApiRequest;
use App\Models\Organization;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/** POST /api/v1/organizations and PUT /api/v1/organizations/{organization} */
class SaveOrganizationRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $change = [
            'code' => fn (string $v) => mb_strtoupper($v),
            'country' => fn (string $v) => mb_strtoupper($v),
            'email' => fn (string $v) => mb_strtolower($v),
        ];

        foreach ($change as $field => $normalize) {
            if (is_string($this->input($field))) {
                $this->merge([$field => $normalize(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $organization = $this->route('organization');
        $types = array_column(OrganizationType::selectable(), 'value');

        if ($organization !== null) {
            // Older records keep a type that is no longer offered until someone changes it.
            $types[] = $organization->organization_type->value;
        }

        return [
            'name' => ['required', ...CommonRules::personName()],
            'code' => $this->codeRules($organization),
            'organization_type' => ['required', 'string', Rule::in($types)],
            'country' => ['required', ...CommonRules::countryCode()],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'email' => ['sometimes', 'nullable', ...CommonRules::email()],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+() .\/-]{5,40}$/'],
            // http(s) only: the website becomes a link.
            'website' => ['sometimes', 'nullable', 'string', 'max:255', 'url:http,https'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.regex' => 'Use 2 to 20 letters, numbers or hyphens.',
            'code.unique' => 'Another organization has this short code.',
            'code.in' => 'Only a platform administrator can change the short code.',
            'website.url' => 'Enter the full address, starting with https://.',
            'phone.regex' => 'Enter a valid phone number.',
            'country.*' => 'Select a valid country (ISO 3166-1 alpha-2 code, e.g. BD).',
        ];
    }

    /** @return list<mixed> */
    private function codeRules(?Organization $organization): array
    {
        if ($organization !== null && ! $this->user()->hasPermission('organizations.update')) {
            return ['sometimes', Rule::in([$organization->code])];
        }

        return [
            $organization === null ? 'bail' : 'sometimes', 'required', 'string', 'regex:/^[A-Z0-9][A-Z0-9-]{0,18}[A-Z0-9]$/',
            Rule::unique('organizations', 'code')->ignore($organization),
        ];
    }
}
