<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiRequest;
use App\Support\Organizations\SettingsCatalogue;
use Illuminate\Validation\Validator;

/** PUT /api/v1/organizations/{organization}/settings and /settings/field. Any part of the settings; an unknown key is an error. */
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
            // Empty is a real value here: every domain is allowed, no procedure is linked.
            array_unshift($rules[$key], 'sometimes', in_array($key, ['allowed_email_domains', 'safety_procedure_url', 'field_gps_accuracy_m', 'field_limits_source'], true) ? 'present' : 'required');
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
            foreach (array_diff_key($this->all(), $this->routeIs('*.settings.field.update') ? array_flip(SettingsCatalogue::field()) : SettingsCatalogue::defaults()) as $key => $value) {
                $validator->errors()->add((string) $key, 'This setting does not exist.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $values = $this->validated();

        foreach (['invitation_expiry_days', 'sample_gps_warning_m', 'holding_warning_hours', 'field_gps_accuracy_m', 'field_keep_days'] as $number) {
            isset($values[$number]) && $values[$number] = (int) $values[$number];
        }

        // Numbers of a form are text; the same number is no change.
        isset($values['field_reading_limits']) && $values['field_reading_limits'] = array_map(fn (array $units) => array_map(fn (array $pair) => array_map(fn ($n) => $n + 0, $pair), $units), $values['field_reading_limits']);

        return $values;
    }
}
