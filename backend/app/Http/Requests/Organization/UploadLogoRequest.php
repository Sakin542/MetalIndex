<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiRequest;
use App\Support\PrivateImages;

/** POST /api/v1/organizations/{organization}/logo (multipart) */
class UploadLogoRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['logo' => PrivateImages::rules()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PrivateImages::messages('logo');
    }
}
