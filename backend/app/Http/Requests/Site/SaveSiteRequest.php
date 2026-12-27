<?php

namespace App\Http\Requests\Site;

use App\Enums\SiteType;
use App\Http\Requests\ApiRequest;
use App\Models\SamplingSite;
use App\Support\Sites\SiteRules;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * POST /projects/{project}/sites, and PUT /sites/{site} with the version the form was opened
 * with; there every field may be left out. Coordinates may be typed as degrees, minutes and seconds.
 */
class SaveSiteRequest extends ApiRequest
{
    /** Said before the form is checked. */
    public function authorize(): bool
    {
        $site = $this->route('site');
        $site === null
            ? Gate::authorize('create', (new SamplingSite)->fill(['project_id' => $this->route('project')->getKey()]))
            : Gate::authorize('update', $site);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $country = $this->input('country');
        $this->merge(SiteRules::prepare([...$this->only(['latitude', 'longitude']), ...(is_string($country) ? ['country' => strtoupper($country)] : [])]));
    }

    public function rules(): array
    {
        $site = $this->route('site');
        $type = $this->has('site_type') ? SiteType::tryFrom((string) $this->scalarInput('site_type')) : $site?->site_type;
        $rules = [...SiteRules::all($type), 'confirm_zero' => ['nullable', 'boolean']];
        if ($site === null) {
            return $rules;
        }
        foreach ($rules as $key => $rule) {
            // The fields of a depth stay required when there is a depth.
            str_contains($key, '*') || $rules[$key] = ['sometimes', ...$rule];
        }

        return [...$rules, 'version' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500'], 'confirm_details' => ['nullable', 'boolean']];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach (SiteRules::depthErrors($this->input('depths') ?? []) as $field => $messages) {
                $validator->errors()->add($field, $messages[0]);
            }
            if ($this->has(['latitude', 'longitude']) && (float) $this->input('latitude') === 0.0 && (float) $this->input('longitude') === 0.0 && ! $this->boolean('confirm_zero')) {
                $validator->errors()->add('confirm_zero', '0, 0 is a place in the Atlantic Ocean. It often means that the coordinates are missing. Is it right?');
            }
        }];
    }

    public function messages(): array
    {
        return SiteRules::messages();
    }

    public function attributes(): array
    {
        return SiteRules::attributes();
    }

    /** Without what is only a question to the form. @return array<string, mixed> */
    public function values(): array
    {
        return SiteRules::columns($this->safe()->except(['version', 'reason', 'confirm_details', 'confirm_zero']));
    }
}
