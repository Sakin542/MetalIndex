<?php

namespace App\Services\Research;

/**
 * Pollution indices in their commonly cited forms; the references are in the catalogue
 * (PollutionIndexSeeder). Pure arithmetic: concentrations and limits in the same unit.
 */
final class IndexCalculator
{
    public const VERSION = '1.0';

    /** code => [names of the classes, upper ends of all but the last], for maps. The same limits as calculate(). */
    public const CLASSES = [
        'HPI' => [['Below critical', 'Above critical'], [100]],
        'HEI' => [['Low', 'Medium', 'High'], [10, 20]],
        'PLI' => [['Unpolluted', 'Polluted'], [1]],
        'CF' => [['Low', 'Moderate', 'Considerable', 'Very high'], [1, 3, 6]],
        'IGEO' => [['Class 0: unpolluted', 'Class 1: unpolluted to moderate', 'Class 2: moderate', 'Class 3: moderate to heavy', 'Class 4: heavy', 'Class 5: heavy to extreme', 'Class 6: extreme'], [0, 1, 2, 3, 4, 5]],
        'EF' => [['Minimal', 'Moderate', 'Significant', 'Very high', 'Extremely high'], [2, 5, 20, 40]],
        'NEMEROW' => [['Clean', 'Warning', 'Slight', 'Moderate', 'Heavy'], [0.7, 1, 2, 3]],
    ];

    /**
     * @param  array<string, float>  $values  metal => concentration
     * @param  array<string, float>  $limits  metal => limit or background
     * @return list<array{code: string, metal: string|null, value: float, class: string, metals: list<string>}>
     */
    public static function calculate(string $medium, array $values, array $limits): array
    {
        $values = array_intersect_key($values, $limits);
        if ($medium === 'solid') {
            $values = array_filter($values, fn (float $v) => $v > 0); // logarithms need a positive value
        }
        if ($values === []) {
            return [];
        }

        $metals = array_keys($values);
        $ratios = array_map(fn (string $m) => $values[$m] / $limits[$m], array_combine($metals, $metals));
        $one = fn (string $code, float $value, string $class, ?string $metal = null) => ['code' => $code, 'metal' => $metal, 'value' => $value, 'class' => $class, 'metals' => $metal === null ? $metals : [$metal]];
        $nemerow = sqrt(((array_sum($ratios) / count($ratios)) ** 2 + max($ratios) ** 2) / 2);
        $results = [];

        if ($medium === 'water') {
            $weights = array_map(fn (string $m) => 1 / $limits[$m], array_combine($metals, $metals));
            $weighted = array_sum(array_map(fn (string $m) => $weights[$m] * $ratios[$m] * 100, $metals));
            $hpi = $weighted / array_sum($weights);
            $hei = array_sum($ratios);
            $results[] = $one('HPI', $hpi, $hpi < 100 ? 'Below critical' : 'Above critical');
            $results[] = $one('HEI', $hei, self::classify($hei, [10 => 'Low', 20 => 'Medium'], 'High'));
        } else {
            $pli = exp(array_sum(array_map(log(...), $ratios)) / count($ratios));
            $results[] = $one('PLI', $pli, $pli <= 1 ? 'Unpolluted' : 'Polluted');
            foreach ($ratios as $metal => $cf) {
                $igeo = log($cf / 1.5, 2);
                $results[] = $one('CF', $cf, self::classify($cf, [1 => 'Low', 3 => 'Moderate', 6 => 'Considerable'], 'Very high'), $metal);
                $results[] = $one('IGEO', $igeo, $igeo <= 0 ? 'Class 0: unpolluted' : ['Class 1: unpolluted to moderate', 'Class 2: moderate', 'Class 3: moderate to heavy', 'Class 4: heavy', 'Class 5: heavy to extreme', 'Class 6: extreme'][min(5, (int) ceil($igeo) - 1)], $metal);
                // Iron is the reference element, when it was measured.
                if (isset($ratios['Fe']) && $metal !== 'Fe') {
                    $ef = $cf / $ratios['Fe'];
                    $results[] = $one('EF', $ef, self::classify($ef, [2 => 'Minimal', 5 => 'Moderate', 20 => 'Significant', 40 => 'Very high'], 'Extremely high'), $metal);
                }
            }
        }
        $results[] = $one('NEMEROW', $nemerow, $nemerow <= 0.7 ? 'Clean' : ($nemerow <= 1 ? 'Warning' : ($nemerow <= 2 ? 'Slight' : ($nemerow <= 3 ? 'Moderate' : 'Heavy'))));

        return $results;
    }

    /** @param  array<int, string>  $steps  upper end => class */
    private static function classify(float $value, array $steps, string $above): string
    {
        foreach ($steps as $end => $class) {
            if ($value < $end) {
                return $class;
            }
        }

        return $above;
    }
}
