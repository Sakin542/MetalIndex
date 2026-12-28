<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;

/**
 * A part of the projected plane, cut into flat trapezoids (metres). Made by overlay(), which
 * lays several shapes over each other in one pass from south to north. From the trapezoids
 * follow the exact area, fair random places and the pieces of a horizontal line.
 */
final class Region
{
    /** Slabs lower than this, in metres, come from rounding. */
    private const FLAT = 1e-6;

    /** Keeps an outline with thousands of long spikes from filling the memory. Real coasts and borders stay far below. */
    private const MAX_PARTS = 200_000;

    /** @var list<float> Area up to and with each trapezoid */
    private array $sums = [];

    /** @var list<array{float, float, list<array{float, float, float, float}>}> y0, y1 and [left0, right0, left1, right1] */
    private array $slabs = [];

    /** @var list<array{int, int}> Trapezoid number => slab, place in the slab */
    private array $index = [];

    private float $total = 0.0;

    /**
     * @param  list<list<list<list<array{float, float}>>>>  $layers  Layer > polygon > ring > [x, y]. Polygons of a layer may overlap.
     * @param  \Closure(list<bool>): list<string>  $sort  Which layers cover a place => names of the regions it belongs to
     * @return array<string, self> Regions without any area are missing
     */
    public static function overlay(array $layers, \Closure $sort): array
    {
        [$edges, $heights] = self::edges($layers);
        $regions = [];
        $names = []; // remembered for each combination of layers
        $active = [];
        $next = 0;
        for ($i = 1; $i < count($heights); $i++) {
            [$y0, $y1] = [$heights[$i - 1], $heights[$i]];
            if ($y1 - $y0 < self::FLAT) {
                $heights[$i] = $y0; // joined with the next slab

                continue;
            }
            $middle = ($y0 + $y1) / 2;
            while ($next < count($edges) && $edges[$next][1] < $middle) {
                $active[] = $edges[$next++];
            }
            $active = array_values(array_filter($active, fn (array $e) => $e[3] > $middle));
            $crossings = array_map(fn (array $e) => [self::at($e, $middle), self::at($e, $y0), self::at($e, $y1), $e[4], $e[5]], $active);
            usort($crossings, fn (array $a, array $b) => $a[0] <=> $b[0]);

            $inside = []; // polygon => odd number of crossings so far
            $covered = array_fill(0, count($layers), 0);
            $open = []; // region => [left0, left1]
            foreach ($crossings as [, $x0, $x1, $layer, $polygon]) {
                $inside[$polygon] = ! ($inside[$polygon] ?? false);
                $covered[$layer] += $inside[$polygon] ? 1 : -1;
                $in = array_map(fn (int $n) => $n > 0, $covered);
                $now = $names[implode('', array_map(intval(...), $in))] ??= $sort($in);
                foreach ($open as $name => [$left0, $left1]) {
                    if (! in_array($name, $now, true)) {
                        ($regions[$name] ??= new self)->add($y0, $y1, [$left0, max($left0, $x0), $left1, max($left1, $x1)]);
                        unset($open[$name]);
                    }
                }
                foreach ($now as $name) {
                    $open[$name] ??= [$x0, $x1];
                }
            }
        }

        return $regions;
    }

    public function area(): float
    {
        return $this->total;
    }

    /** A random place. Every square metre has the same chance: first a trapezoid by its area, then a place inside it. @return array{float, float} */
    public function pick(SeededRandom $random): array
    {
        $at = $random->next() * $this->total;
        [$low, $high] = [0, count($this->sums) - 1];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $this->sums[$middle] > $at ? $high = $middle : $low = $middle + 1;
        }
        [$slab, $place] = $this->index[$low];
        [$y0, $y1, $parts] = $this->slabs[$slab];
        [$left0, $right0, $left1, $right1] = $parts[$place];
        [$w0, $w1] = [$right0 - $left0, $right1 - $left1];
        $u = $random->next();
        // More places where the trapezoid is wider.
        $t = abs($w1 - $w0) < 1e-9 * ($w0 + $w1) ? $u : (sqrt($w0 ** 2 + $u * ($w1 ** 2 - $w0 ** 2)) - $w0) / ($w1 - $w0);
        $left = $left0 + ($left1 - $left0) * $t;

        return [$left + $random->next() * ($w0 + ($w1 - $w0) * $t), $y0 + ($y1 - $y0) * $t];
    }

    /** The pieces of the horizontal line at $y, from west to east. @return list<array{float, float}> */
    public function row(float $y): array
    {
        [$low, $high] = [0, count($this->slabs)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $this->slabs[$middle][1] > $y ? $high = $middle : $low = $middle + 1;
        }
        if ($low === count($this->slabs) || $this->slabs[$low][0] > $y) {
            return [];
        }
        [$y0, $y1, $parts] = $this->slabs[$low];
        $t = ($y - $y0) / ($y1 - $y0);

        return array_map(fn (array $p) => [$p[0] + ($p[2] - $p[0]) * $t, $p[1] + ($p[3] - $p[1]) * $t], $parts);
    }

    public function contains(float $x, float $y): bool
    {
        foreach ($this->row($y) as [$left, $right]) {
            if ($x >= $left && $x <= $right) {
                return true;
            }
        }

        return false;
    }

    /** @return array{float, float} Lowest and highest y */
    public function heights(): array
    {
        return [$this->slabs[0][0], $this->slabs[count($this->slabs) - 1][1]];
    }

    /** For the map. @return array{type: string, coordinates: list<mixed>} */
    public function geojson(Projection $projection): array
    {
        $place = fn (float $x, float $y) => array_map(fn (float $n) => round($n, 6), $projection->inverse($x, $y));
        $shapes = [];
        foreach ($this->slabs as [$y0, $y1, $parts]) {
            foreach ($parts as [$left0, $right0, $left1, $right1]) {
                $shapes[] = [[$place($left0, $y0), $place($right0, $y0), $place($right1, $y1), $place($left1, $y1), $place($left0, $y0)]];
            }
        }

        return ['type' => 'MultiPolygon', 'coordinates' => $shapes];
    }

    /** @param  array{float, float, float, float}  $part */
    private function add(float $y0, float $y1, array $part): void
    {
        $area = ($part[1] - $part[0] + $part[3] - $part[2]) / 2 * ($y1 - $y0);
        if ($area <= 0) {
            return;
        }
        count($this->index) < self::MAX_PARTS || throw ApiException::unprocessable('The outlines of this plan are too detailed to calculate with. Simplify them first.');
        $slab = count($this->slabs) - 1;
        if ($slab < 0 || $this->slabs[$slab][0] !== $y0) {
            $this->slabs[++$slab] = [$y0, $y1, []];
        }
        $this->index[] = [$slab, count($this->slabs[$slab][2])];
        $this->slabs[$slab][2][] = $part;
        $this->sums[] = $this->total += $area;
    }

    private static function at(array $edge, float $y): float
    {
        [$x0, $y0, $x1, $y1] = $edge;

        return $x0 + ($x1 - $x0) * min(1, max(0, ($y - $y0) / ($y1 - $y0)));
    }

    /**
     * All sides that are not horizontal, lowest first, and every height at which something changes.
     *
     * @return array{list<array{float, float, float, float, int, string}>, list<float>}
     */
    private static function edges(array $layers): array
    {
        $edges = [];
        $heights = [];
        foreach ($layers as $layer => $polygons) {
            foreach ($polygons as $p => $rings) {
                foreach ($rings as $ring) {
                    for ($i = 1; $i < count($ring); $i++) {
                        [[$x0, $y0], [$x1, $y1]] = $ring[$i - 1][1] <= $ring[$i][1] ? [$ring[$i - 1], $ring[$i]] : [$ring[$i], $ring[$i - 1]];
                        $heights[] = $y0;
                        $heights[] = $y1;
                        $y0 < $y1 && $edges[] = [$x0, $y0, $x1, $y1, $layer, "{$layer}-{$p}"];
                    }
                }
            }
        }
        usort($edges, fn (array $a, array $b) => $a[1] <=> $b[1]);

        foreach ($edges as $i => [$x0, $y0, $x1, $y1, , $polygon]) {
            [$west, $east] = [min($x0, $x1), max($x0, $x1)];
            for ($j = $i + 1; $j < count($edges) && $edges[$j][1] < $y1; $j++) {
                [$u0, $v0, $u1, $v1, , $other] = $edges[$j];
                // Lines of one polygon never cross: Boundary has checked it.
                if ($other === $polygon || max($u0, $u1) < $west || min($u0, $u1) > $east) {
                    continue;
                }
                $cross = ($x1 - $x0) * ($v1 - $v0) - ($y1 - $y0) * ($u1 - $u0);
                if ($cross === 0.0) {
                    continue;
                }
                $t = (($u0 - $x0) * ($v1 - $v0) - ($v0 - $y0) * ($u1 - $u0)) / $cross;
                $s = (($u0 - $x0) * ($y1 - $y0) - ($v0 - $y0) * ($x1 - $x0)) / $cross;
                $t > 0 && $t < 1 && $s > 0 && $s < 1 && $heights[] = $y0 + ($y1 - $y0) * $t;
            }
        }
        sort($heights);

        return [$edges, $heights];
    }
}
