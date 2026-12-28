<?php

namespace App\Support\Sampling;

/** Guidance only: how many samples estimate a mean with a given margin of error. */
final class SampleSize
{
    /** Confidence in percent => z, two-sided */
    public const Z = [80 => 1.2816, 90 => 1.6449, 95 => 1.9600, 98 => 2.3263, 99 => 2.5758];

    /** @return array{points: int, z: float, formula: string, assumptions: list<string>} */
    public static function forMean(float $deviation, float $margin, int $confidence): array
    {
        $z = self::Z[$confidence];

        return [
            'points' => max(2, (int) ceil(($z * $deviation / $margin) ** 2)),
            'z' => $z,
            'formula' => 'n = (z · s / E)², rounded up',
            'assumptions' => [
                'The samples are independent of each other. Places close together are often alike, and then more samples are needed.',
                'The samples are drawn at random from the area.',
                'The mean is roughly normally distributed: true for normal values or for about 30 samples and more. Concentrations are often skewed.',
                'The standard deviation is known, e.g. from a pilot study or an earlier paper with the same unit.',
            ],
        ];
    }
}
