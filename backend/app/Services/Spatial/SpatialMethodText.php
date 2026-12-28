<?php

namespace App\Services\Spatial;

use App\Enums\SpatialKind;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;

/** The method in words, for the methods section of a paper. Every number is one that was saved with the result. */
class SpatialMethodText
{
    public function of(SpatialAnalysis $analysis, SpatialAnalysisVersion $version): string
    {
        $data = $version->data;
        $filters = $version->filters;
        $counts = $data['counts'];
        $unit = $data['unit'] === null ? '' : " ({$data['unit']})";
        $days = $data['found']['dates'];
        $text = [$version->isPreliminary() ? 'PRELIMINARY: this analysis uses results that are not approved.' : null];
        $text[] = "{$analysis->kind->label()} of {$data['subject']['name']}{$unit} in ".mb_strtolower($data['environment'])." was analysed with {$counts['sites']} sites, {$counts['samples']} samples and {$counts['results']} results".($days === null ? '' : ", collected from {$days[0]} to {$days[1]}").'.';
        $text[] = ['latest' => 'Each site is represented by its latest sampling day', 'mean' => 'Each site is represented by the mean of its samples', 'median' => 'Each site is represented by the median of its samples', 'maximum' => 'Each site is represented by its highest sample'][$filters['site_value']].'; laboratory replicates of a sample were averaged first.';
        if ($counts['below_limit'] > 0) {
            $text[] = "{$counts['below_limit']} results were below the detection limit and replaced by ".['half' => 'half of it', 'sqrt2' => 'the limit divided by the square root of 2', 'limit' => 'the limit itself'][$filters['below_limit']].'.';
        }
        $filters['excluded'] === [] || $text[] = 'Sites left out by hand: '.implode('; ', array_map(fn (array $row) => "site {$row['site_id']} ({$row['reason']})", $filters['excluded'])).'.';
        array_push($text, ...$this->method($analysis->kind, $version->settings, $version->result));
        if ($data['limit'] !== null) {
            $text[] = match ($data['limit']['from']) {
                'standard' => 'Limits: '.implode('; ', array_map(fn (array $r) => "{$r['value']} {$r['unit']} ({$r['standard']}".($r['version'] === null ? '' : ", {$r['version']}").", {$r['environment']})", $data['limit']['rows'])).'.',
                'custom' => 'Limits set by the researchers: '.implode(', ', $data['limit']['values'])." {$data['unit']}. Reason: {$data['limit']['reason']}. Source: {$data['limit']['source']}.",
                default => 'Limits: the published classes of the index, at '.implode(', ', $data['limit']['values']).'.',
            };
        }
        $text[] = "Distances and areas were calculated in metres in the {$data['projection']['name']} projection centred on {$data['projection']['centre'][1]}, {$data['projection']['centre'][0]} (latitude, longitude).";
        $data['layers'] === [] || $text[] = 'Map layers: '.implode('; ', array_map(fn (array $l) => "{$l['name']} ({$l['source']}, {$l['data_date']}, {$l['license']})", array_values($data['layers']))).'.';
        $software = $version->software;
        $text[] = "Calculated on {$version->created_at->toDateString()} with MetalIndex {$software['application']}, spatial method version {$software['method']} (Python {$software['python']}, NumPy {$software['numpy']}, SciPy {$software['scipy']}, Shapely {$software['shapely']}, PyKrige {$software['pykrige']}); random seed {$version->seed}, result version {$version->number}.";

        return implode("\n", array_filter($text));
    }

    /** @return list<string> */
    private function method(SpatialKind $kind, array $settings, array $result): array
    {
        $near = fn (array $w) => $w['type'] === 'distance' ? "sites within {$w['distance']} m" : "the {$w['neighbours']} nearest sites";

        return match ($kind) {
            SpatialKind::Distribution => [
                'Classes: '.['equal' => 'equal intervals', 'quantile' => 'quantiles', 'natural' => 'natural breaks (Fisher-Jenks)', 'limits' => 'at the limits'][$settings['classes']].'.',
                isset($result['moran']['refused']) ? '' : "Global Moran's I was {$result['moran']['i']} (expected {$result['moran']['expected']}, z = {$result['moran']['z']}, p = {$result['moran']['p']}, two-sided, under randomisation) with row-standardised weights and {$near($result['moran']['weights'])} as neighbours.",
            ],
            SpatialKind::Heatmap => ["Density with a quartic kernel and a radius of {$settings['radius']} m, ".($settings['weight'] === 'value' ? 'weighted by the values. Places with many samples look higher; the map is for exploration only.' : 'counting sites. It shows where samples were taken, not pollution.')],
            SpatialKind::Hotspots => [($settings['statistic'] === 'gi' ? 'Getis-Ord Gi* (Ord and Getis 1995)' : "Local Moran's I (Anselin 1995)")." with {$near($settings['weights'])} as neighbours. Pseudo p-values come from {$settings['permutations']} conditional permutations, two-sided; significance level {$settings['significance']}".($settings['fdr'] ? ' after correction for multiple tests (false discovery rate, Benjamini and Hochberg 1995)' : ', without correction for multiple tests')
                .". {$result['significant_before']} sites were significant before the correction and {$result['significant_after']} after it. A hotspot is a place where high values lie together; it does not say that a limit is exceeded."],
            SpatialKind::Buffers => ['Rings up to '.implode(', ', $settings['rings']).' m around '.match (true) {
                $settings['around'] === 'sites' => 'chosen sites', $settings['around'] === 'drawn' => 'a drawn shape', default => 'the shapes of a map layer'
            }.($settings['merged'] ? ', merged, so each site counts once for its nearest shape.' : ', for each shape apart; a site can be near several of them.')
                .(isset($result['compare']['p']) ? " Sites inside (n = {$result['compare']['inside']['count']}) and outside (n = {$result['compare']['outside']['count']}) were compared with the Mann-Whitney U test (U = {$result['compare']['u']}, two-sided p = {$result['compare']['p']})." : '')],
            SpatialKind::Distance => ["Straight-line distance from each site to the nearest shape, searched up to {$settings['search']} m.", implode(' ', array_map(fn (array $t) => isset($t['rho']) ? "{$t['key']}: Spearman's rho = {$t['rho']}, p = {$t['p']}, n = {$t['n']}." : '', $result['targets'])), 'A relation between distance and concentration does not prove where the metal comes from.'],
            SpatialKind::Zones => isset($result['zones']) ? [...$this->surface($settings, $result), 'Zones are where the estimated surface lies between the limits. They are estimated, not measured.', 'This is a research result, not an official declaration.'] : ['Measured sites were sorted into classes by the limits. Nothing was estimated between them.', 'This is a research result, not an official declaration.'],
            SpatialKind::Contours => [...$this->surface($settings, $result), 'Contour lines at '.implode(', ', $result['contours']['levels']).($result['contours']['smoothing'] > 0 ? ", after smoothing the surface with a Gaussian of {$result['contours']['smoothing']} cells" : ', without smoothing').'.'],
            SpatialKind::Interpolation => $this->surface($settings, $result),
        };
    }

    /** @return list<string> */
    private function surface(array $settings, array $result): array
    {
        $kriging = $result['method'] === 'kriging';
        $own = $result['validation'][$result['method']];
        $v = $result['variogram'];

        return [
            $kriging
                ? "Ordinary kriging with the {$settings['kriging']['neighbours']} nearest sites and a {$v['model']} variogram (nugget {$v['nugget']}, sill {$v['sill']}, range {$v['range']} m, ".($v['fitted'] ? 'fitted by least squares' : 'set by the researchers').').'
                : "Inverse distance weighting with power {$settings['idw']['power']} and up to {$settings['idw']['neighbours']} nearest sites".($settings['idw']['radius'] === null ? '' : " within {$settings['idw']['radius']} m").'.',
            $result['log'] ? 'Values were transformed with the natural logarithm; '.($kriging ? 'the back-transformation is the unbiased one for lognormal kriging (Cressie 1993), so the map shows the mean.' : 'the map shows the weighted geometric mean.') : '',
            "Cells of {$result['grid']['cell']} m; no estimate farther than {$result['max_distance']} m from a site".($result['extrapolated'] ? ', extrapolated beyond the outermost sites' : ' or beyond the outermost sites').'.',
            isset($own['rmse']) ? "Leave-one-out cross-validation: mean error {$own['me']}, mean absolute error {$own['mae']}, root mean square error {$own['rmse']} (n = {$own['n']})." : '',
        ];
    }
}
