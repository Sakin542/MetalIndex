<?php

namespace App\Support\Sampling;

/** A line such as a river, as one or more paths in the plane. Distances run along the line, from its first point on. */
final class Line
{
    /** @param  list<list<array{float, float}>>  $paths */
    public function __construct(private readonly array $paths) {}

    public function length(): float
    {
        return array_sum(array_map(fn (array $s) => $s[4], $this->sides()));
    }

    /** @return array{float, float} */
    public function at(float $distance): array
    {
        $sides = $this->sides();
        foreach ($sides as $i => [$x0, $y0, $x1, $y1, $length]) {
            if ($distance <= $length || $i === count($sides) - 1) {
                $t = min(1, $distance / $length);

                return [$x0 + ($x1 - $x0) * $t, $y0 + ($y1 - $y0) * $t];
            }
            $distance -= $length;
        }
    }

    /**
     * Only the pieces where points may be.
     *
     * @param  list<list<list<array{float, float}>>>  $polygons  Everything whose outline can end a piece
     * @param  \Closure(float, float): bool  $allowed
     */
    public function cut(array $polygons, \Closure $allowed): self
    {
        $borders = [];
        foreach ($polygons as $rings) {
            foreach ($rings as $ring) {
                for ($i = 1; $i < count($ring); $i++) {
                    $borders[] = [...$ring[$i - 1], ...$ring[$i]];
                }
            }
        }
        $pieces = [];
        foreach ($this->sides() as [$x0, $y0, $x1, $y1]) {
            $cuts = [0.0, 1.0];
            foreach ($borders as [$u0, $v0, $u1, $v1]) {
                $cross = ($x1 - $x0) * ($v1 - $v0) - ($y1 - $y0) * ($u1 - $u0);
                if ($cross == 0) {
                    continue;
                }
                $t = (($u0 - $x0) * ($v1 - $v0) - ($v0 - $y0) * ($u1 - $u0)) / $cross;
                $s = (($u0 - $x0) * ($y1 - $y0) - ($v0 - $y0) * ($x1 - $x0)) / $cross;
                $t > 0 && $t < 1 && $s >= 0 && $s <= 1 && $cuts[] = $t;
            }
            sort($cuts);
            for ($i = 1; $i < count($cuts); $i++) {
                $middle = ($cuts[$i - 1] + $cuts[$i]) / 2;
                if ($allowed($x0 + ($x1 - $x0) * $middle, $y0 + ($y1 - $y0) * $middle)) {
                    $pieces[] = array_map(fn (float $t) => [$x0 + ($x1 - $x0) * $t, $y0 + ($y1 - $y0) * $t], [$cuts[$i - 1], $cuts[$i]]);
                }
            }
        }

        return new self($pieces);
    }

    /** @return list<array{float, float, float, float, float}> Start, end and length */
    private function sides(): array
    {
        static $known = new \WeakMap;

        return $known[$this] ??= array_values(array_filter(array_merge(...array_map(fn (array $path) => array_map(
            fn (array $a, array $b) => [...$a, ...$b, hypot($b[0] - $a[0], $b[1] - $a[1])], array_slice($path, 0, -1), array_slice($path, 1),
        ), $this->paths)), fn (array $s) => $s[4] > 0));
    }
}
