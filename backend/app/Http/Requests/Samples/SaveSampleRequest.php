<?php

namespace App\Http\Requests\Samples;

use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Models\Sample;
use App\Support\Samples\SampleRules;
use Illuminate\Validation\Rule;

/** POST /projects/{project}/samples, POST …/samples/check and PUT /samples/{sample}. What belongs together is checked by the service. */
class SaveSampleRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(SampleRules::prepare($this->only(['latitude', 'longitude'])));
    }

    public function rules(): array
    {
        /** @var Sample|null $sample */
        $sample = $this->route('sample');
        $type = SampleType::tryFrom((string) $this->scalarInput('sample_type', $sample?->sample_type->value)) ?? $sample?->sample_type;
        $rules = SampleRules::all($type);
        if ($sample !== null) {
            foreach (['sampling_site_id', 'sample_type'] as $field) {
                array_unshift($rules[$field], 'sometimes');
            }
        }

        return [
            ...$rules,
            // A new sample is planned or collected; a planned one can be collected with the form.
            'status' => ['sometimes', Rule::in(['planned', 'collected'])],
            'version' => [$sample === null ? 'prohibited' : 'required', 'integer'], 'sample_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'], 'request_key' => ['nullable', 'string', 'max:36', 'regex:/^[A-Za-z0-9-]+$/D'], 'confirm_details' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return SampleRules::messages();
    }

    public function attributes(): array
    {
        return SampleRules::attributes();
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return array_diff_key($this->validated(), ['sample_id' => 0]);
    }
}
