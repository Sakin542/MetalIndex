<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Rules\MetalChoice;
use Illuminate\Validation\Rule;

/** POST /analytical-methods and PUT /analytical-methods/{method}: a published method, by its reference and link only. */
class SaveAnalyticalMethodRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return [
            'method_code' => [...$needed, 'string', 'max:50'], 'name' => [...$needed, 'string', 'max:255'], 'kind' => [...$needed, Rule::in(['preparation', 'measurement'])], 'technique' => [...$needed, 'string', 'max:100'],
            'publisher' => $text(150), 'revision' => ['sometimes', 'required', 'string', 'max:20'], 'published' => $text(40), 'applicable_sample_types' => ['sometimes', 'nullable', 'array'], 'applicable_sample_types.*' => [Rule::in(array_column(SampleType::OFFERED, 'value')), 'distinct'],
            'fractions' => ['sometimes', 'nullable', 'array'], 'fractions.*' => [Rule::in(['dissolved', 'total']), 'distinct'], 'listed_analytes' => $text(2000), 'scope_note' => $text(2000), 'source_name' => $text(255), 'source_url' => ['sometimes', 'nullable', 'url:https,http', 'max:500'],
            'replaced_by_id' => ['sometimes', 'nullable', 'integer', Rule::in(\App\Models\AnalyticalMethod::query()->whereKey($this->integer('replaced_by_id'))->pluck('id'))], 'metals' => ['sometimes', 'array', 'max:100'], 'metals.*.heavy_metal_id' => ['required', 'integer', 'distinct', MetalChoice::any()], 'metals.*.note' => ['nullable', 'string', 'max:500'],
            'checked' => ['sometimes', 'boolean'],
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
