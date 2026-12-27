<?php

namespace App\Support\Sites;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * An uploaded photo, drawn again from its pixels. That proves it is a picture, and leaves
 * out everything hidden in the file: the place, the time, the camera and its serial number.
 * The place and the day are read first and given back separately.
 */
final readonly class PhotoFile
{
    public const MAX_KB = 10240;

    /** Decoding needs 4 bytes for each pixel. Phones take 12 to 50 million. */
    private const MAX_PIXELS = 50_000_000;

    private const LONGEST_SIDE = 4096;

    private const THUMBNAIL = 480;

    /** @param  array{float, float}|null  $place  [latitude, longitude] */
    private function __construct(public string $image, public string $thumbnail, public string $mime, public string $extension, public ?array $place, public ?string $takenOn) {}

    /** @return list<mixed> */
    public static function rules(): array
    {
        return ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:'.self::MAX_KB];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $type = 'Choose a JPG, PNG or WebP picture.';

        return ['photo.required' => 'Choose a photo.', 'photo.mimes' => $type, 'photo.extensions' => $type, 'photo.max' => 'A photo can be 10 MB at most.', 'photo.uploaded' => 'The photo could not be uploaded. It can be 10 MB at most.'];
    }

    /** @throws ValidationException */
    public static function from(UploadedFile $file): self
    {
        $path = $file->getRealPath();
        $size = @getimagesize($path) ?: self::fail('This file is not a picture that can be read.');
        $size[0] * $size[1] <= self::MAX_PIXELS || self::fail('This picture has too many pixels. The limit is 50 megapixels.');
        ini_set('memory_limit', '512M');

        $image = @imagecreatefromstring((string) file_get_contents($path)) ?: self::fail('This file is not a picture that can be read.');
        $exif = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (@exif_read_data($path) ?: []) : [];
        // Smaller first: turning a picture needs its memory twice.
        $image = self::turn(self::scale($image, self::LONGEST_SIDE), (int) ($exif['Orientation'] ?? 1));
        [$mime, $extension] = match ($size[2]) {
            IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_WEBP => ['image/webp', 'webp'], default => ['image/jpeg', 'jpg'],
        };

        return new self(self::encode($image, $extension), self::encode(self::onWhite(self::scale($image, self::THUMBNAIL)), 'jpg'), $mime, $extension, self::place($exif), self::day($exif));
    }

    private static function scale(GdImage $image, int $longest): GdImage
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $factor = $longest / max($width, $height);

        return $factor >= 1 ? $image : imagescale($image, max(1, (int) round($width * $factor)), max(1, (int) round($height * $factor)));
    }

    /** The way the camera was held is written in the hidden data, so it has to be applied before that is gone. */
    private static function turn(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180, 6, 7 => 270, 5, 8 => 90, default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private static function onWhite(GdImage $image): GdImage
    {
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $canvas;
    }

    private static function encode(GdImage $image, string $extension): string
    {
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        match ($extension) {
            'png' => imagepng($image), 'webp' => imagewebp($image, null, 88), default => imagejpeg($image, null, 88),
        };

        return (string) ob_get_clean();
    }

    /** @return array{float, float}|null */
    private static function place(array $exif): ?array
    {
        $degrees = function (string $key, string $negative) use ($exif): ?float {
            $parts = $exif[$key] ?? null;
            if (! is_array($parts) || count($parts) !== 3) {
                return null;
            }
            $value = 0.0;
            foreach (array_values($parts) as $i => $part) {
                [$top, $bottom] = array_pad(explode('/', (string) $part), 2, '1');
                if (! is_numeric($top) || ! is_numeric($bottom) || (float) $bottom === 0.0) {
                    return null;
                }
                $value += (float) $top / (float) $bottom / 60 ** $i;
            }

            return ($exif["{$key}Ref"] ?? '') === $negative ? -$value : $value;
        };
        [$latitude, $longitude] = [$degrees('GPSLatitude', 'S'), $degrees('GPSLongitude', 'W')];

        return $latitude === null || $longitude === null || abs($latitude) > 90 || abs($longitude) > 180 ? null : [$latitude, $longitude];
    }

    private static function day(array $exif): ?string
    {
        $text = $exif['DateTimeOriginal'] ?? null;

        return is_string($text) && preg_match('/^(\d{4}):(\d\d):(\d\d) /', $text, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && "{$m[1]}-{$m[2]}-{$m[3]}" <= now()->addDay()->toDateString()
            ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['photo' => [$message]]);
    }
}
