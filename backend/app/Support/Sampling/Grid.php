<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;

/** Square and triangular grids. They work in a plane that is already turned, so rows are horizontal. */
final class Grid
{
    /**
     * @param  'square'|'triangular'  $pattern
     * @param  array{float, float}  $base  A place on the grid
     * @param  array{float, float}  $shift  Moves the grid, as a part of its spacing and of the distance of its rows
     */
    public function __construct(private readonly string $pattern, private readonly array $base = [0.0, 0.0], private readonly array $shift = [0.0, 0.0]) {}

    /** From the northern row to the southern one, each from west to east. @return list<array{float, float}> */
    public function points(Region $region, float $spacing): array
    {
        $expected = $region->area() / ($spacing * $this->rowHeight($spacing));
        $expected <= 4 * Generator::MAX_POINTS || self::tooMany($spacing);

        [$low, $high] = $region->heights();
        $height = $this->rowHeight($spacing);
        [$x0, $y0] = [$this->base[0] + $this->shift[0] * $spacing, $this->base[1] + $this->shift[1] * $height];
        $points = [];
        for ($row = (int) floor(($high - $y0) / $height); $row >= ceil(($low - $y0) / $height); $row--) {
            $start = $x0 + ($this->pattern === 'triangular' && $row % 2 !== 0 ? $spacing / 2 : 0);
            foreach ($region->row($y0 + $row * $height) as [$left, $right]) {
                for ($i = (int) ceil(($left - $start) / $spacing); $start + $i * $spacing < $right; $i++) {
                    $points[] = [$start + $i * $spacing, $y0 + $row * $height];
                }
            }
        }

        return $points;
    }

    /** The spacing, in whole centimetres, that comes closest to a number of points. @return array{float, int} Spacing and points */
    public function forCount(Region $region, int $count): array
    {
        $guess = sqrt($region->area() / $count / ($this->rowHeight(1.0)));
        [$low, $high] = [$guess / 3, $guess * 4];
        $best = [round($guess, 2), PHP_INT_MAX];
        while ($high - $low > 0.005) {
            $spacing = max(0.01, round(($low + $high) / 2, 2));
            $found = count($this->points($region, $spacing));
            if (abs($found - $count) < abs($best[1] - $count)) {
                $best = [$spacing, $found];
            }
            if ($found === $count) {
                break;
            }
            $found > $count ? $low = ($low + $high) / 2 : $high = ($low + $high) / 2;
        }

        return $best;
    }

    public static function tooMany(float $spacing): never
    {
        throw ApiException::unprocessable('A spacing of '.number_format($spacing).' m gives more than '.number_format(Generator::MAX_POINTS).' points, which is the limit of a plan. Use a larger spacing or a smaller area.');
    }

    private function rowHeight(float $spacing): float
    {
        return $this->pattern === 'triangular' ? $spacing * sqrt(3) / 2 : $spacing;
    }

    /** Lines of the grid inside the area, each as pieces of [x from, x to, y]. A triangular grid has lines in three directions. @return list<array{float, float, float}> */
    public function rows(Region $region, float $spacing): array
    {
        [$low, $high] = $region->heights();
        $height = $this->rowHeight($spacing);
        $y0 = $this->base[1] + $this->shift[1] * $height;
        $lines = [];
        for ($row = ceil(($low - $y0) / $height); $row <= ($high - $y0) / $height; $row++) {
            foreach ($region->row($y0 + $row * $height) as [$left, $right]) {
                $lines[] = [$left, $right, $y0 + $row * $height];
            }
        }

        return $lines;
    }
}
