<?php

namespace App\Http\Requests\Metal;

use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\ValidatesUnitForMedium;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/metals
 *
 * Optionally accepts a "standards" array so a metal and its reference values
 * can be created in one atomic request.
 */
class StoreMetalRequest extends ApiRequest
{
    use ValidatesUnitForMedium;

    /** Normalise "pb" / "PB" to the chemical notation "Pb" before validating. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('symbol'))) {
            $this->merge(['symbol' => ucfirst(strtolower(trim($this->input('symbol'))))]);
        }
    }

    public function rules(): array
    {
        return [
            'symbol' => ['required', 'string', 'regex:/^[A-Z][a-z]{0,2}$/', Rule::unique('metals', 'symbol')],
            'name' => ['required', 'string', 'min:2', 'max:50', Rule::unique('metals', 'name')],
            'atomic_number' => ['required', 'integer', 'between:1,118', Rule::unique('metals', 'atomic_number')],
            'atomic_weight' => ['nullable', 'numeric', 'gt:0', 'max:300', 'decimal:0,4'],

            'standards' => ['sometimes', 'array', 'max:20'],
            'standards.*' => ['array:medium,reference_type,authority,value,unit,source,effective_date'],
            'standards.*.medium' => ['required', Rule::enum(EnvironmentalMedium::class)],
            'standards.*.reference_type' => ['required', Rule::enum(ReferenceType::class)],
            'standards.*.authority' => ['required', 'string', 'max:100'],
            'standards.*.value' => ['required', ...CommonRules::concentration(allowZero: false)],
            'standards.*.unit' => ['required', ...CommonRules::concentrationUnit()],
            'standards.*.source' => ['nullable', 'string', 'max:255'],
            'standards.*.effective_date' => ['nullable', ...CommonRules::pastDate()],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $seen = [];

                foreach ((array) $this->input('standards', []) as $i => $standard) {
                    if (! is_array($standard)) {
                        continue;
                    }

                    $this->checkUnitForMedium($validator, $standard['medium'] ?? null, $standard['unit'] ?? null, "standards.{$i}.unit");

                    // The same authority may appear only once per medium.
                    $key = mb_strtolower(json_encode([$standard['medium'] ?? null, $standard['authority'] ?? null]));
                    if (isset($seen[$key])) {
                        $validator->errors()->add(
                            "standards.{$i}.authority",
                            "This authority is already listed for this medium (see standards.{$seen[$key]})."
                        );
                    }
                    $seen[$key] ??= $i;
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'symbol.regex' => 'The symbol must be a chemical symbol such as Pb or Cd.',
            'symbol.unique' => 'A metal with this symbol already exists.',
            'name.unique' => 'A metal with this name already exists.',
            'atomic_number.unique' => 'A metal with this atomic number already exists.',
        ];
    }

    public function attributes(): array
    {
        return [
            'standards.*.medium' => 'standard medium',
            'standards.*.reference_type' => 'standard reference type',
            'standards.*.authority' => 'standard authority',
            'standards.*.value' => 'standard value',
            'standards.*.unit' => 'standard unit',
            'standards.*.source' => 'standard source',
            'standards.*.effective_date' => 'standard effective date',
        ];
    }
}
