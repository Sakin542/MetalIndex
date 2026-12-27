<?php

namespace App\Http\Requests\Project;

use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;

/** PUT /projects/{project}/study-area. The outline is checked by App\Support\Projects\Boundary. */
class SaveStudyAreaRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'country' => ['required', ...CommonRules::countryCode()],
            'division' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'subdistrict' => ['sometimes', 'nullable', 'string', 'max:100'],
            'land_use' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pollution_sources' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'boundary' => ['sometimes', 'nullable', 'array'],
            // null while there is no study area yet
            'version' => ['present', 'nullable', 'integer'],
        ];
    }
}
