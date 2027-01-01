<?php

namespace App\Http\Requests\Laboratory;

use App\Http\Requests\ApiRequest;

/** POST /laboratories/{laboratory}/accreditations and PUT /accreditations/{accreditation}: what the certificate says. */
class SaveAccreditationRequest extends ApiRequest
{
    public function rules(): array
    {
        $new = $this->isMethod('post');
        $needed = $new ? ['required'] : ['sometimes', 'required'];
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return [
            ...($new ? ['request_key' => ['required', 'uuid']] : []), 'accreditation_body_id' => [...$needed, 'integer'], 'standard' => [...$needed, 'string', 'max:100'], 'certificate_number' => [...$needed, 'string', 'max:100'],
            'issued_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($this->filled('issued_on') ? ['after:issued_on'] : [])], 'public_url' => ['sometimes', 'nullable', 'url:https,http', 'max:500'], 'marks' => $text(255), 'note' => $text(1000),
            ...($new ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
