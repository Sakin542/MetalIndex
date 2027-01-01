<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Rules\MetalChoice;
use Illuminate\Validation\Rule;

/** POST /laboratories/{laboratory}/methods with its first draft, and PUT /method-versions/{version}. */
class SaveLaboratoryMethodRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return [
            ...($new ? ['request_key' => ['required', 'uuid'], 'analytical_method_id' => ['nullable', 'integer', Rule::in(\App\Models\AnalyticalMethod::query()->whereKey($this->integer('analytical_method_id'))->pluck('id'))], 'kind' => ['sometimes', Rule::in(['preparation', 'measurement'])],
                'code' => ['nullable', 'string', 'max:50'], 'name' => ['nullable', 'string', 'max:255']] : ['version' => ['required', 'integer']]),
            'technique' => $text(100), 'sop_number' => $text(100), 'changes' => $text(5000), 'metal_ids' => ['sometimes', 'array', 'max:100', MetalChoice::active($this->route('version')?->metal_ids ?? [])], 'metal_ids.*' => ['integer', 'distinct'],
            'sample_types' => ['sometimes', 'array'], 'sample_types.*' => [Rule::in(array_column(SampleType::OFFERED, 'value')), 'distinct'], 'fractions' => ['sometimes', 'nullable', 'array'], 'fractions.*' => [Rule::in(['dissolved', 'total']), 'distinct'],
            'instrument_ids' => ['sometimes', 'array', 'max:50'], 'instrument_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<string, mixed> With the IDs as numbers, as they are compared and stored */
    public function values(): array
    {
        $values = $this->validated();
        foreach (['metal_ids', 'instrument_ids'] as $key) {
            isset($values[$key]) && $values[$key] = array_values(array_map(intval(...), $values[$key]));
        }

        return $values;
    }
}
