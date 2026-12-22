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

        foreach (['name', 'organization', 'department'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
                $normalized[$field] = $value === '' && $field === 'department' ? null : $value;
            }
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = mb_strtolower(trim($this->input('email')));
        }

        if (is_string($this->input('country'))) {
            $normalized['country'] = strtoupper(trim($this->input('country')));
        }

        $this->merge($normalized);
    }
}
