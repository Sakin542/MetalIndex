<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Rules\MetalChoice;
use Illuminate\Validation\Rule;

/** POST /accreditations/{accreditation}/scope-lines: one line, as in the scope document. */
class SaveScopeLineRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'heavy_metal_id' => ['required', 'integer', MetalChoice::active()], 'sample_type' => ['required', Rule::in(array_column(SampleType::OFFERED, 'value'))], 'analytical_method_id' => ['nullable', 'integer'], 'laboratory_method_id' => ['nullable', 'integer'],
            'wording' => ['nullable', 'string', 'max:1000'], 'range' => ['nullable', 'string', 'max:255'], 'location' => ['nullable', 'string', 'max:255'], 'from_on' => ['nullable', 'date_format:Y-m-d'], 'until_on' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from_on') ? ['after_or_equal:from_on'] : [])],
        ];
    }
}
