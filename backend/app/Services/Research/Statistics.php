<?php

namespace App\Services\Research;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Statistics over the rows of Concentrations::approved(). Nothing to calculate = null. */
final class Statistics
{
    public const GROUPS = ['none', 'site', 'project', 'sample_type', 'month', 'year'];

    /** Two-sided 95 % quantiles of the t distribution for 1 to 30 degrees of freedom. */
    private const T95 = [1 => 12.706, 4.303, 3.182, 2.776, 2.571, 2.447, 2.365, 2.306, 2.262, 2.228, 2.201, 2.179, 2.160, 2.145, 2.131, 2.120, 2.110, 2.101, 2.093, 2.086, 2.080, 2.074, 2.069, 2.064, 2.060, 2.056, 2.052, 2.048, 2.045, 2.042];

    /** @param  Collection<int, array<string, mixed>>  $rows */
    public static function describe(Collection $rows, string $groupBy = 'none'): ?array
    {
        $name = fn (array $row) => match ($groupBy) {
            'site' => $row['site'], 'project' => $row['project'], 'sample_type' => $row['type'],
            'month' => substr($row['date'], 0, 7), 'year' => substr($row['date'], 0, 4), default => 'All results',
        };

        return $rows->isEmpty() ? null : ['groups' => $rows->groupBy($name)->sortKeys()->map(fn (Collection $group, string|int $label) => [
            'name' => (string) $label,
            'metals' => $group->groupBy('metal')->map(fn (Collection $g, string $metal) => ['metal' => $metal, ...self::summary($g->pluck('value')->all()), 'below_limit' => $g->where('below_limit', true)->count()])->values()->all(),
        ])->values()->all()];
    }

    /** @param  non-empty-list<float>  $values */
    public static function summary(array $values): array
    {
        sort($values);
        $n = count($values);
        $mean = array_sum($values) / $n;
        $sd = $n > 1 ? sqrt(array_sum(array_map(fn (float $v) => ($v - $mean) ** 2, $values)) / ($n - 1)) : null;

        return [
            'n' => $n, 'mean' => $mean, 'median' => ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2, 'sd' => $sd,
            'min' => $values[0], 'max' => $values[$n - 1], 'cv' => $sd !== null && $mean > 0 ? $sd / $mean * 100 : null,
        ];
    }

    /** Tukey's fences; fewer than five values say nothing. @param  list<float>  $values  @return array{float, float}|null */
    public static function usualRange(array $values): ?array
    {
        $n = count($values);
        if ($n < 5) {
            return null;
        }
        sort($values);
        $quartile = function (float $p) use ($values, $n) {
            $at = $p * ($n - 1);

            return $values[(int) floor($at)] + ($at - floor($at)) * ($values[(int) ceil($at)] - $values[(int) floor($at)]);
        };
        [$q1, $q3] = [$quartile(0.25), $quartile(0.75)];

        return [$q1 - 1.5 * ($q3 - $q1), $q3 + 1.5 * ($q3 - $q1)];
    }

    /** Pearson's r of every pair of metals that at least three samples have in common. */
    public static function correlation(Collection $rows): ?array
    {
        $means = $rows->groupBy('metal')->map(fn (Collection $g) => $g->groupBy('sample_id')->map(fn (Collection $s) => $s->avg('value')));
        $metals = $means->keys()->all();
        $pairs = [];

        foreach ($metals as $i => $a) {
            foreach (array_slice($metals, $i + 1) as $b) {
                $samples = $means[$a]->keys()->intersect($means[$b]->keys());
                $r = self::pearson($samples->map(fn ($id) => $means[$a][$id])->values()->all(), $samples->map(fn ($id) => $means[$b][$id])->values()->all());
                if ($r !== null) {
                    $pairs[] = ['a' => $a, 'b' => $b, 'r' => $r, 'n' => $samples->count()];
                }
            }
        }

        return $pairs === [] ? null : ['metals' => $metals, 'pairs' => $pairs];
    }

    /** @param  list<float>  $x  @param  list<float>  $y */
    private static function pearson(array $x, array $y): ?float
    {
        $fit = self::fit($x, $y);

        return $fit === null || $fit['syy'] <= 0 ? null : max(-1.0, min(1.0, $fit['sxy'] / sqrt($fit['sxx'] * $fit['syy'])));
    }

    /** Least squares; needs three points on different x. */
    private static function fit(array $x, array $y): ?array
    {
        $n = count($x);
        if ($n < 3) {
            return null;
        }
        [$mx, $my] = [array_sum($x) / $n, array_sum($y) / $n];
        $sxx = $sxy = $syy = 0.0;
        foreach ($x as $i => $value) {
            $sxx += ($value - $mx) ** 2;
            $sxy += ($value - $mx) * ($y[$i] - $my);
            $syy += ($y[$i] - $my) ** 2;
        }

        return $sxx <= 0 ? null : ['n' => $n, 'mx' => $mx, 'slope' => $sxy / $sxx, 'intercept' => $my - $sxy / $sxx * $mx, 'sxx' => $sxx, 'sxy' => $sxy, 'syy' => $syy];
    }

    /** A straight line through the daily means; with a horizon also what it would reach. */
    public static function trend(Collection $rows, ?int $horizonDays = null): ?array
    {
        $points = $rows->groupBy('date')->sortKeys()->map(fn (Collection $day, string $date) => ['date' => $date, 'value' => $day->avg('value'), 'n' => $day->count()])->values();
        if ($points->isEmpty()) {
            return null;
        }
        $first = CarbonImmutable::parse($points[0]['date']);
        $days = $points->map(fn (array $p) => (float) $first->diffInDays($p['date']))->all();
        $fit = self::fit($days, $points->pluck('value')->all());
        if ($fit === null) {
            return null;
        }

        $residual = max(0.0, $fit['syy'] - $fit['slope'] * $fit['sxy']);
        $output = [
            'points' => $points->all(), 'n' => $fit['n'], 'slope_per_day' => $fit['slope'], 'slope_per_year' => $fit['slope'] * 365.25, 'intercept' => $fit['intercept'],
            'r_squared' => $fit['syy'] > 0 ? 1 - $residual / $fit['syy'] : null,
        ];

        if ($horizonDays !== null) {
            $error = sqrt($residual / ($fit['n'] - 2));
            $t = self::T95[$fit['n'] - 2] ?? 1.96;
            $last = end($days);
            $steps = min(12, $horizonDays);
            $output['forecast'] = array_map(function (int $step) use ($fit, $first, $last, $horizonDays, $steps, $error, $t) {
                $day = $last + (int) round($horizonDays * $step / $steps);
                $value = $fit['intercept'] + $fit['slope'] * $day;
                $margin = $t * $error * sqrt(1 + 1 / $fit['n'] + ($day - $fit['mx']) ** 2 / $fit['sxx']);

                return ['date' => $first->addDays((int) $day)->toDateString(), 'value' => max(0.0, $value), 'low' => max(0.0, $value - $margin), 'high' => max(0.0, $value + $margin)];
            }, range(1, $steps));
        }

        return $output;
    }
}
