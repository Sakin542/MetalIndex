<?php

namespace App\Http\Requests\Laboratory;

use App\Http\Requests\ApiRequest;

/** POST /laboratories/{laboratory}/instruments and PUT /instruments/{instrument}. Its state and calibrations have routes of their own. */
class SaveInstrumentRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return [
            'name' => [...$needed, 'string', 'max:255'], 'instrument_type' => [...$needed, 'string', 'max:50'], 'instrument_code' => ['sometimes', ...($new ? ['nullable'] : ['required']), 'string', 'max:50', 'regex:/^[\pL\pN._\/-]+$/u'],
            'manufacturer' => $text(100), 'model' => $text(100), 'serial_number' => $text(100), 'no_serial_reason' => $text(500), 'room' => $text(100), 'installed_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'responsible_id' => ['sometimes', 'nullable', 'integer'],
            'calibration_interval_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'], 'maintenance_interval_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'], 'remarks' => $text(5000),
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
