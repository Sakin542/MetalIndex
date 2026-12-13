<?php

namespace App\Http\Requests\Metal;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/**
 * PUT/PATCH /api/v1/metals/{metal}. Every field is optional; only the fields
 * sent are validated and changed. Standards are managed via /standards.
 */
class UpdateMetalRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('symbol'))) {
            $this->merge(['symbol' => ucfirst(strtolower(trim($this->input('symbol'))))]);
        }
    }

    public function rules(): array
    {
        $metal = $this->route('metal');

        return [
            'symbol' => ['sometimes', 'required', 'string', 'regex:/^[A-Z][a-z]{0,2}$/', Rule::unique('metals', 'symbol')->ignore($metal)],
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:50', Rule::unique('metals', 'name')->ignore($metal)],
            'atomic_number' => ['sometimes', 'required', 'integer', 'between:1,118', Rule::unique('metals', 'atomic_number')->ignore($metal)],
            'atomic_weight' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:300', 'decimal:0,4'],
        ];
    }

    public function messages(): array
    {
        return (new StoreMetalRequest)->messages();
    }
}
