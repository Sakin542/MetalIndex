<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\LaboratoryRole;
use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/** POST /laboratories/{laboratory}/people and PUT /laboratory-people/{member}. */
class SaveLaboratoryPersonRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return [
            ...($new ? ['user_id' => ['nullable', 'integer', 'required_without:name', 'prohibits:name']] : []), 'name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'role' => [...$needed, Rule::enum(LaboratoryRole::class)], 'job_title' => $text(150), 'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($this->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'email' => ['sometimes', 'nullable', ...CommonRules::email()], 'phone' => $text(40), 'qualifications' => $text(5000),
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }

    public function messages(): array
    {
        return ['user_id.required_without' => 'Choose a person, or enter the name of somebody without an account.'];
    }
}
