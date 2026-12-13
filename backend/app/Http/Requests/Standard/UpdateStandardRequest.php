<?php

namespace App\Http\Requests\Standard;

use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\ValidatesUnitForMedium;
use App\Models\Standard;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PUT/PATCH /api/v1/standards/{standard}. Fields are optional; cross-field
 * checks combine the sent values with the stored ones.
 */
class UpdateStandardRequest extends ApiRequest
{
    use ValidatesUnitForMedium;

    public function rules(): array
    {
        /** @var Standard $standard */
        $standard = $this->route('standard');

        return [
            'metal_id' => ['sometimes', 'required', 'integer', Rule::exists('metals', 'id')],
            'medium' => ['sometimes', 'required', Rule::enum(EnvironmentalMedium::class)],
            'reference_type' => ['sometimes', 'required', Rule::enum(ReferenceType::class)],
            'authority' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('standards', 'authority')
                    ->ignore($standard)
                    ->where(fn ($query) => $query
                        ->where('metal_id', $this->scalarInput('metal_id', $standard->metal_id))
                        ->where('medium', $this->scalarInput('medium', $standard->medium->value))),
            ],
            'value' => ['sometimes', 'required', ...CommonRules::concentration(allowZero: false)],
            'unit' => ['sometimes', 'required', ...CommonRules::concentrationUnit()],
            'source' => ['sometimes', 'nullable', 'string', 'max:255'],
            'effective_date' => ['sometimes', 'nullable', ...CommonRules::pastDate()],
        ];
    }

    public function after(): array
    {
        /** @var Standard $standard */
        $standard = $this->route('standard');

        return [
            fn (Validator $validator) => $this->checkUnitForMedium(
                $validator,
                $this->input('medium', $standard->medium),
                $this->input('unit', $standard->unit),
                $this->has('unit') ? 'unit' : 'medium',
            ),
        ];
    }

    public function messages(): array
    {
        return (new StoreStandardRequest)->messages();
    }
}
