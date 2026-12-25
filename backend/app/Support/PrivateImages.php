<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profile photos and logos: kept on the private disk and served through the API only. */
final class PrivateImages
{
    public const DISK = 'local';

    /** Accepts pictures browsers can show safely. SVG is refused: it can contain scripts. */
    public static function rules(): array
    {
        return [
            'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp',
            'max:'.config('metalindex.uploads.photo_max_kb'),
            'dimensions:max_width=6000,max_height=6000',
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $field): array
    {
        $type = "The {$field} must be a JPG, PNG or WebP image.";

        return [
            "{$field}.image" => $type,
            "{$field}.mimes" => $type,
            "{$field}.extensions" => $type,
            "{$field}.max" => "The {$field} must not be larger than 2 MB.",
            "{$field}.uploaded" => "The {$field} could not be uploaded. It must not be larger than 2 MB.",
        ];
    }

    public static function store(UploadedFile $image, string $folder): string
    {
        // store() makes up a random name and takes the extension from the content.
        return $image->store($folder, self::DISK)
            ?: throw new ApiException('The picture could not be saved. Please try again.', 500);
    }

    /** Deletes only files that store() made in this folder. */
    public static function delete(?string $path, string $folder): void
    {
        if ($path !== null && preg_match('#^'.preg_quote($folder, '#').'/[A-Za-z0-9]+\.[a-z]+$#', $path) === 1) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function response(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path);
    }
}
