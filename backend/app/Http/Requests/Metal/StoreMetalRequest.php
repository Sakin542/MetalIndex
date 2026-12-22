<?php

namespace App\Http\Requests\Metal;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/metals
 *
 * Standard limits are managed separately (standards database), so they are
 * not accepted here.
 */
class StoreMetalRequest extends ApiRequest
{
    /** Normalise "pb" / "PB" to the chemical notation "Pb" before validating. */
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
        return [
            'symbol' => ['required', 'string', 'regex:/^[A-Z][a-z]{0,2}$/', Rule::unique('heavy_metals', 'symbol')],
            'name' => ['required', 'string', 'min:2', 'max:50', Rule::unique('heavy_metals', 'name')],
            'atomic_number' => ['nullable', 'integer', 'between:1,118', Rule::unique('heavy_metals', 'atomic_number')],
            'atomic_mass' => ['nullable', 'numeric', 'gt:0', 'max:300', 'decimal:0,4'],
            'chemical_group' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'symbol.regex' => 'The symbol must be a chemical symbol such as Pb or Cd.',
            'symbol.unique' => 'A metal with this symbol already exists.',
            'name.unique' => 'A metal with this name already exists.',
            'atomic_number.unique' => 'A metal with this atomic number already exists.',
        ];
    }
}
