<?php

namespace App\Http\Requests\Laboratory;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** POST /instruments/{instrument}/calibrations. */
class SaveCalibrationRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['calibration', 'maintenance'])], 'done_on' => ['required', 'date_format:Y-m-d'], 'done_by' => ['required', 'string', 'max:150'], 'result' => ['required', Rule::in(['passed', 'failed'])],
            'certificate_number' => ['nullable', 'string', 'max:100'], 'next_due_on' => ['nullable', 'date_format:Y-m-d', 'after:done_on'], 'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
