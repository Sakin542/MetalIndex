<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Models\LaboratoryAuthorization;
use Illuminate\Validation\Rule;

/** POST /laboratories/{laboratory}/authorizations. */
class SaveAuthorizationRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'], 'laboratory_member_id' => ['required', 'integer'], 'laboratory_method_id' => ['required', 'integer'], 'instrument_id' => ['nullable', 'integer'],
            'sample_types' => ['required', 'array', 'min:1'], 'sample_types.*' => [Rule::in(array_column(SampleType::OFFERED, 'value')), 'distinct'], 'work' => ['required', 'array', 'min:1'], 'work.*' => [Rule::in(LaboratoryAuthorization::WORK), 'distinct'],
            'valid_from' => ['required', 'date_format:Y-m-d'], 'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'], 'evidence' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
