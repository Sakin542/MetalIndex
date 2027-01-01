<?php

namespace App\Support\Field;

use GdImage;
use Illuminate\Validation\ValidationException;

/** A signature that was drawn with a finger, a pen or a mouse. */
final class SignaturePicture
{
    private const MAX_PIXELS = 4_000_000;

    /** Drawn again from its pixels, so that it is a picture and nothing else. */
    public static function from(string $text): string
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['image' => [$why]]);
        $raw = base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $text), true) ?: $fail('The signature is not a picture that can be read.');
        $size = @getimagesizefromstring($raw);
        $size !== false && $size[2] === IMAGETYPE_PNG && $size[0] * $size[1] <= self::MAX_PIXELS || $fail('The signature is not a picture that can be read.');
        $image = @imagecreatefromstring($raw) ?: $fail('The signature is not a picture that can be read.');
        self::isEmpty($image) && $fail('The signature is empty. Sign once more.');
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** Whether every place has the same colour. */
    private static function isEmpty(GdImage $image): bool
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $first = imagecolorat($image, 0, 0);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($image, $x, $y) !== $first) {
                    return false;
                }
            }
        }

        return true;
    }
}
