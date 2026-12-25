<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;

/** POST /api/v1/auth/profile/photo (multipart). The type is read from the content, not the file name. */
class UploadPhotoRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'photo' => [
                'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp',
                'max:'.config('metalindex.uploads.photo_max_kb'),
                'dimensions:max_width=6000,max_height=6000',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $type = 'The photo must be a JPG, PNG or WebP image.';

        return [
            'photo.image' => $type,
            'photo.mimes' => $type,
            'photo.extensions' => $type,
            'photo.max' => 'The photo must not be larger than 2 MB.',
            'photo.uploaded' => 'The photo could not be uploaded. It must not be larger than 2 MB.',
        ];
    }
}
