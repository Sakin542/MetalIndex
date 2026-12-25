<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;

/** POST /api/v1/organizations/{organization}/suspend (needs a reason) and /archive (needs the password) */
class ChangeOrganizationStatusRequest extends ApiRequest
{
    use ConfirmsPassword;

    public function rules(): array
    {
        return $this->routeIs('api.v1.organizations.suspend')
            ? ['reason' => ['required', 'string', 'min:3', 'max:500']]
            : ['reason' => ['nullable', 'string', 'max:500'], 'current_password' => $this->passwordRules()];
    }
}
