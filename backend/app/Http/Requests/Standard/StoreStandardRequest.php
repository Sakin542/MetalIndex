<?php

namespace App\Http\Requests\Standard;

use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\ValidatesUnitForMedium;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** POST /api/v1/standards */
class StoreStandardRequest extends ApiRequest
{
    use ValidatesUnitForMedium;

    public function rules(): array
    {
        return [
            'metal_id' => ['required', 'integer', Rule::exists('metals', 'id')],
            'medium' => ['required', Rule::enum(EnvironmentalMedium::class)],
            'reference_type' => ['required', Rule::enum(ReferenceType::class)],
            'authority' => [
                'required', 'string', 'max:100',
                // One value per metal + medium + authority (mirrors the DB unique index).
                Rule::unique('standards', 'authority')->where(fn ($query) => $query
                    ->where('metal_id', $this->scalarInput('metal_id'))
                    ->where('medium', $this->scalarInput('medium'))),
            ],
            'value' => ['required', ...CommonRules::concentration(allowZero: false)],
            'unit' => ['required', ...CommonRules::concentrationUnit()],
            'source' => ['nullable', 'string', 'max:255'],
            'effective_date' => ['nullable', ...CommonRules::pastDate()],
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkUnitForMedium(
                $validator, $this->input('medium'), $this->input('unit'), 'unit'
            ),
        ];
    }

    public function messages(): array
    {
        return [
            'metal_id.exists' => 'The selected metal does not exist.',
            'authority.unique' => 'This authority already has a standard for this metal and medium.',
        ];
    }
}
