<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;

/** POST and PUT /api/v1/organizations/{organization}/departments. DepartmentService checks the head and the code. */
class SaveDepartmentRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'head_member_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Use letters, numbers and hyphens only.'];
    }
}
