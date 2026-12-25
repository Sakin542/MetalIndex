<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiRequest;

/** POST /api/v1/role-requests/{id}/approve|reject. A rejection needs a note. */
class ReviewRoleRequestRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'note' => [$this->routeIs('api.v1.role-requests.reject') ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required' => 'Tell the user why the request was rejected.'];
    }
}
