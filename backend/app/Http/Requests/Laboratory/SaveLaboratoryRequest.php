<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\LaboratoryType;
use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use App\Models\Laboratory;
use App\Support\CommonRules;
use App\Support\Tenancy\TenantRule;
use Illuminate\Validation\Rule;

/** POST /laboratories and PUT /laboratories/{laboratory}. */
class SaveLaboratoryRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];
        $contacts = [];
        foreach (Laboratory::CONTACTS as $for) {
            $contacts["contacts.{$for}"] = ['sometimes', 'nullable', 'array:name,email,phone'];
            $contacts["contacts.{$for}.name"] = $contacts["contacts.{$for}.phone"] = ['nullable', 'string', 'max:150'];
            $contacts["contacts.{$for}.email"] = ['nullable', ...CommonRules::email()];
        }

        return [
            'name' => [...$needed, 'string', 'max:255'], 'name_bn' => $text(255), 'laboratory_code' => ['sometimes', ...($new ? ['nullable'] : ['required']), 'string', 'max:50', 'regex:/^[\pL\pN._\/-]+$/u', TenantRule::unique(Laboratory::class, 'laboratory_code')->ignore($this->route('laboratory'))],
            'type' => ['sometimes', 'nullable', Rule::enum(LaboratoryType::class)], 'registration_number' => $text(100), 'address' => $text(255), 'city' => $text(100), 'country' => [...$needed, ...CommonRules::countryCode()],
            'latitude' => ['sometimes', 'nullable', 'required_with:longitude', ...CommonRules::latitude()], 'longitude' => ['sometimes', 'nullable', 'required_with:latitude', ...CommonRules::longitude()],
            'phone' => $text(40), 'email' => ['sometimes', 'nullable', ...CommonRules::email()], 'website' => ['sometimes', 'nullable', 'url:https,http', 'max:255'], 'timezone' => ['sometimes', 'nullable', 'timezone:all'],
            'opening_hours' => $text(500), 'sample_types' => ['sometimes', 'nullable', 'array'], 'sample_types.*' => [Rule::in(array_column(SampleType::OFFERED, 'value')), 'distinct'], 'delivery_instructions' => $text(2000),
            'contacts' => ['sometimes', 'nullable', 'array:'.implode(',', Laboratory::CONTACTS)], ...$contacts, 'confirmed' => ['sometimes', 'boolean'],
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
