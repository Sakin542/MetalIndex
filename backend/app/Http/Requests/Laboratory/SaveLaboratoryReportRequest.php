<?php

namespace App\Http\Requests\Laboratory;

use App\Http\Requests\ApiRequest;
use App\Rules\MetalChoice;

/** POST /laboratories/{laboratory}/reports and PUT /laboratory-reports/{report}, while it is a draft. */
class SaveLaboratoryReportRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];
        $day = ['sometimes', 'nullable', 'date_format:Y-m-d'];

        return [
            ...($new ? ['request_key' => ['required', 'uuid']] : []), 'number' => [...$needed, 'string', 'max:100'], 'customer' => $text(255), 'project_id' => ['sometimes', 'nullable', 'integer'], 'container_ids' => ['sometimes', 'array', 'max:500'], 'container_ids.*' => ['integer', 'distinct'],
            'received_on' => $day, 'analysed_from' => $day, 'analysed_until' => $day, 'issued_on' => $day, 'authorized_by' => $text(150), 'subcontracted' => $text(1000), 'accreditation_statement' => $text(1000),
            'metal_ids' => ['sometimes', 'nullable', 'array', 'max:100', MetalChoice::active($this->route('report')?->metal_ids ?? [])], 'metal_ids.*' => ['integer', 'distinct'], 'method_version_ids' => ['sometimes', 'nullable', 'array', 'max:50'], 'method_version_ids.*' => ['integer', 'distinct'],
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }

    /** @return array<string, mixed> With the IDs as numbers, as they are compared and stored */
    public function values(): array
    {
        $values = $this->validated();
        foreach (['metal_ids', 'method_version_ids', 'container_ids'] as $key) {
            isset($values[$key]) && $values[$key] = array_values(array_map(intval(...), $values[$key]));
        }

        return $values;
    }
}
