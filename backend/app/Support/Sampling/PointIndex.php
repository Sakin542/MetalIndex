<?php

namespace App\Support\Sampling;

/** Finds the nearest of many places in the plane without looking at all of them: they are kept in square cells. */
final class PointIndex
{
    /** @var array<string, list<array{float, float}>> */
    private array $cells = [];

    private int $count = 0;

    /** Lowest and highest cell. @var array{int, int, int, int} */
    private array $edge = [PHP_INT_MAX, PHP_INT_MIN, PHP_INT_MAX, PHP_INT_MIN];

    public function __construct(private readonly float $cell) {}

    /** @param  list<array{float, float}>  $points */
    public static function of(array $points): self
    {
        [$xs, $ys] = [array_column($points, 0) ?: [0], array_column($points, 1) ?: [0]];
        $index = new self(max(1, max(max($xs) - min($xs), max($ys) - min($ys)) / max(1, sqrt(count($points)))));
        array_walk($points, fn (array $p) => $index->add($p[0], $p[1]));

        return $index;
    }

    public function add(float $x, float $y): void
    {
        [$i, $j] = [(int) floor($x / $this->cell), (int) floor($y / $this->cell)];
        $this->cells["{$i},{$j}"][] = [$x, $y];
        $this->count++;
        $this->edge = [min($this->edge[0], $i), max($this->edge[1], $i), min($this->edge[2], $j), max($this->edge[3], $j)];
    }

    /** Metres to the nearest place. $self: the place itself is in here once and does not count. */
    public function nearest(float $x, float $y, bool $self = false): ?float
    {
        if ($this->count <= ($self ? 1 : 0)) {
            return null;
        }
        [$i, $j] = [(int) floor($x / $this->cell), (int) floor($y / $this->cell)];
        $best = INF;
        // Start at the first ring of cells that can have anything.
        $ring = max(0, $this->edge[0] - $i, $i - $this->edge[1], $this->edge[2] - $j, $j - $this->edge[3]);
        for (; $best > ($ring - 1) * $this->cell; $ring++) {
            for ($a = max($i - $ring, $this->edge[0]); $a <= min($i + $ring, $this->edge[1]); $a++) {
                $step = abs($a - $i) === $ring || $ring === 0 ? 1 : 2 * $ring;
                for ($b = $j - $ring; $b <= $j + $ring; $b += $step) {
                    foreach ($this->cells["{$a},{$b}"] ?? [] as [$px, $py]) {
                        $distance = hypot($px - $x, $py - $y);
                        if ($self && $distance === 0.0) {
                            $self = false;

                            continue;
                        }
                        $best = min($best, $distance);
                    }
                }
            }
        }

        return $best;
    }
}
