<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiRequest;
use App\Support\Organizations\SettingsCatalogue;
use Illuminate\Validation\Validator;

/** PUT /api/v1/organizations/{organization}/settings. Any part of the settings; an unknown key is an error. */
class UpdateSettingsRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $domains = $this->input('allowed_email_domains');

        if (is_array($domains)) {
            $this->merge(['allowed_email_domains' => array_map(
                fn ($domain) => is_string($domain) ? ltrim(mb_strtolower(trim($domain)), '@') : $domain,
                array_values($domains),
            )]);
        }
    }

    public function rules(): array
    {
        $rules = SettingsCatalogue::rules();

        foreach (array_keys(SettingsCatalogue::defaults()) as $key) {
            // An empty list of domains is a real value: every domain is allowed.
            array_unshift($rules[$key], 'sometimes', $key === 'allowed_email_domains' ? 'present' : 'required');
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['allowed_email_domains.*.regex' => 'Enter domains like university.edu.'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff_key($this->all(), SettingsCatalogue::defaults()) as $key => $value) {
                $validator->errors()->add((string) $key, 'This setting does not exist.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $values = $this->validated();

        if (isset($values['invitation_expiry_days'])) {
            $values['invitation_expiry_days'] = (int) $values['invitation_expiry_days'];
        }

        return $values;
    }
}
