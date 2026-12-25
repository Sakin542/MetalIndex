<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\Access\Concerns\ConfirmsPassword;
use App\Http\Requests\ApiRequest;

/** POST /api/v1/organizations/{organization}/transfer-ownership */
class TransferOwnershipRequest extends ApiRequest
{
    use ConfirmsPassword;

    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer', 'min:1'],
            'current_password' => $this->passwordRules(),
        ];
    }
}
