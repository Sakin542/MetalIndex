<?php

namespace App\Services\Spatial;

use App\Models\SpatialAnalysisVersion;

/** What is different between two versions, and which results caused it. */
class VersionCompare
{
    /** @return array<string, mixed> */
    public function between(SpatialAnalysisVersion $old, SpatialAnalysisVersion $new): array
    {
        $before = array_column($old->inputs, null, 'id');
        $after = array_column($new->inputs, null, 'id');
        $row = fn (array $site) => ['id' => $site['id'], 'name' => $site['name']];
        $changed = [];
        foreach (array_intersect_key($after, $before) as $id => $site) {
            $was = $before[$id];
            // As text: IDs, values and the mark "below the limit" together.
            $results = fn (array $from, array $without) => array_values(array_diff_key(self::byText($from['results']), self::byText($without['results'])));
            $moved = [$was['lng'], $was['lat']] != [$site['lng'], $site['lat']];
            $added = $results($site, $was);
            $removed = $results($was, $site);
            if ($moved || $added !== [] || $removed !== [] || $was['value'] != $site['value']) {
                $changed[] = [...$row($site), 'old' => $was['value'], 'new' => $site['value'], 'moved' => $moved, 'results_added' => array_column($added, 0), 'results_removed' => array_column($removed, 0)];
            }
        }

        return [
            'from' => $old->number, 'to' => $new->number, 'reason' => $new->reason,
            'filters' => self::settings($old->filters, $new->filters), 'settings' => self::settings([...$old->settings, 'seed' => $old->seed], [...$new->settings, 'seed' => $new->seed]),
            'software' => self::settings($old->software, $new->software), 'limit' => self::settings(['values' => $old->data['limit']['values'] ?? null], ['values' => $new->data['limit']['values'] ?? null]),
            'layers' => self::settings(array_map(self::layer(...), $old->data['layers']), array_map(self::layer(...), $new->data['layers'])),
            'sites_added' => array_values(array_map(fn (array $s) => [...$row($s), 'value' => $s['value'], 'results' => array_column($s['results'], 0)], array_diff_key($after, $before))),
            'sites_removed' => array_values(array_map(fn (array $s) => [...$row($s), 'value' => $s['value']], array_diff_key($before, $after))), 'sites_changed' => $changed,
            'summary' => ['old' => self::numbers($old), 'new' => self::numbers($new)],
        ];
    }

    private static function byText(array $results): array
    {
        return array_combine(array_map(json_encode(...), $results), $results);
    }

    private static function layer(array $source): string
    {
        return "{$source['name']}, version {$source['layer_version']}";
    }

    /** @return list<array{key: string, old: mixed, new: mixed}> */
    private static function settings(array $old, array $new): array
    {
        $rows = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            // Drawn shapes are long; that they differ is enough.
            if (($old[$key] ?? null) != ($new[$key] ?? null)) {
                $rows[] = ['key' => $key, 'old' => $key === 'shape' ? null : ($old[$key] ?? null), 'new' => $key === 'shape' ? null : ($new[$key] ?? null)];
            }
        }

        return $rows;
    }

    /** @return array<string, float|int|null> */
    private static function numbers(SpatialAnalysisVersion $version): array
    {
        $values = array_column($version->inputs, 'value');
        sort($values);
        $n = count($values);
        $result = $version->result;

        return [
            'sites' => $n, 'min' => $values[0], 'max' => end($values), 'mean' => (float) sprintf('%.8g', array_sum($values) / $n), 'median' => ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2,
            'moran' => $result['moran']['i'] ?? null, 'significant' => $result['significant_after'] ?? null, 'rmse' => isset($result['method']) ? ($result['validation'][$result['method']]['rmse'] ?? null) : null, 'covered_km2' => $result['covered_km2'] ?? null,
        ];
    }
}
