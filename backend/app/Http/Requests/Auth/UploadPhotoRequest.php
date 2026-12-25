<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Support\PrivateImages;

/** POST /api/v1/auth/profile/photo (multipart). The type is read from the content, not the file name. */
class UploadPhotoRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['photo' => PrivateImages::rules()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PrivateImages::messages('photo');
    }
}
