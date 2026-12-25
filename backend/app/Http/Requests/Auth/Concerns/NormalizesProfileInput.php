<?php

namespace App\Http\Requests\Auth\Concerns;

/**
 * Trims text fields, lower-cases the email and upper-cases the country code
 * before validation, so "  Jane@Lab.ORG " and "bd" are stored consistently.
 */
trait NormalizesProfileInput
{
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['name', 'organization', 'department', 'research_field', 'orcid'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
                $normalized[$field] = $value === '' && in_array($field, ['department', 'research_field', 'orcid'], true) ? null : $value;
            }
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = mb_strtolower(trim($this->input('email')));
        }

        if (is_string($this->input('country'))) {
            $normalized['country'] = strtoupper(trim($this->input('country')));
        }

        // People paste the whole https://orcid.org/... link.
        if (isset($normalized['orcid'])) {
            $normalized['orcid'] = strtoupper((string) preg_replace('#^https?://orcid\.org/#i', '', $normalized['orcid']));
        }

        $this->merge($normalized);
    }

    /**
     * Validated data with API field names mapped to User columns: the API's
     * `organization` (free text) is stored as `affiliation`.
     *
     * @return array<string, mixed>
     */
    public function userAttributes(): array
    {
        $data = $this->validated();
        unset($data['requested_role']); // not a User column, see RegisterRequest::requestedRole()

        if (array_key_exists('organization', $data)) {
            $data['affiliation'] = $data['organization'];
            unset($data['organization']);
        }

        return $data;
    }
}
