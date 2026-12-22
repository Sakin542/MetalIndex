<?php

namespace App\Http\Requests\Metal;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/**
 * PUT/PATCH /api/v1/metals/{metal}. Every field is optional; only the fields
 * sent are validated and changed.
 */
class UpdateMetalRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('symbol'))) {
            $this->merge(['symbol' => ucfirst(strtolower(trim($this->input('symbol'))))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $metal = $this->route('metal');

        return [
            'symbol' => ['sometimes', 'required', 'string', 'regex:/^[A-Z][a-z]{0,2}$/', Rule::unique('heavy_metals', 'symbol')->ignore($metal)],
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:50', Rule::unique('heavy_metals', 'name')->ignore($metal)],
            'atomic_number' => ['sometimes', 'nullable', 'integer', 'between:1,118', Rule::unique('heavy_metals', 'atomic_number')->ignore($metal)],
            'atomic_mass' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:300', 'decimal:0,4'],
            'chemical_group' => ['sometimes', 'nullable', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new StoreMetalRequest)->messages();
    }
}
