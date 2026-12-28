<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;

/**
 * Shares points between strata by weight: the largest remainder method (Hamilton). Strata
 * whose share is below the minimum get the minimum, and the rest is shared between the others.
 */
final class Allocation
{
    /** @param  list<float>  $weights  Larger than 0  @return list<int> Together exactly $total */
    public static function share(int $total, array $weights, int $minimum): array
    {
        $needed = count($weights) * $minimum;
        $needed <= $total || throw ApiException::unprocessable(count($weights)." strata with at least {$minimum} points each need {$needed} points, but the plan has {$total}.");

        $open = $weights;
        $rest = $total;
        do {
            $sum = array_sum($open);
            $low = array_filter($open, fn (float|int $weight) => $rest * $weight / $sum < $minimum);
            $open = array_diff_key($open, $low);
            $rest -= count($low) * $minimum;
        } while ($low !== [] && $open !== []);

        $shares = array_fill(0, count($weights), $minimum);
        $sum = array_sum($open);
        $remainders = [];
        foreach ($open as $i => $weight) {
            $exact = $rest * $weight / $sum;
            $shares[$i] = (int) floor($exact + 1e-9);
            $remainders[$i] = $exact - $shares[$i];
        }
        arsort($remainders); // stable: of two equal ones the first stratum comes first
        foreach (array_slice(array_keys($remainders), 0, $total - array_sum($shares)) as $i) {
            $shares[$i]++;
        }

        return $shares;
    }
}
