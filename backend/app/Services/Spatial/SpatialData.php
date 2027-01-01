<?php

namespace App\Services\Spatial;

use App\Enums\EnvironmentalMedium;
use App\Enums\QaqcRecordType;
use App\Enums\QaqcResultStatus;
use App\Enums\QcKind;
use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Models\IndexResult;
use App\Models\Measurement;
use App\Models\PollutionIndex;
use App\Models\QAQCRecord;
use App\Models\SamplingPlanPoint;
use App\Services\Research\Concentrations;
use App\Services\Units\UnitConverter;
use App\Support\Spatial\AnalysisFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One value per sampling site, made from the results that the filters choose.
 *
 * Laboratory replicates are averaged to one value per sample, so a sample counts once.
 * Quality control measurements are left out. A result below the detection limit is
 * replaced as the person chose and stays marked. Nothing is left out silently: whatever
 * is not used is counted.
 */
class SpatialData
{
    /** A measurement with a record of one of these kinds is a control, not a result of the site. A "duplicate" is averaged like a replicate. */
    private const CONTROLS = [QaqcRecordType::Blank, QaqcRecordType::CertifiedReferenceMaterial, QaqcRecordType::SpikeRecovery, QaqcRecordType::CalibrationCheck, QaqcRecordType::LaboratoryControlSample];

    private const BELOW = ['half' => 0.5, 'sqrt2' => M_SQRT1_2, 'limit' => 1.0];

    /**
     * @param  array<string, mixed>  $filters  AnalysisFilters::clean()
     * @param  bool  $combine  Sites at the same place become one
     * @return array{sites: list<array<string, mixed>>, counts: array<string, int>, unit: string|null, mixes: list<array{code: string, message: string}>, notes: list<string>, outliers: list<int>, found: array<string, mixed>}
     */
    public function read(int $projectId, array $filters, bool $combine = false): array
    {
        $medium = SampleType::from($filters['environment'])->medium() === EnvironmentalMedium::Water ? 'water' : 'solid';
        $rows = $filters['index_id'] === null ? $this->measurements($projectId, $filters) : $this->indices($projectId, $filters);
        $counts = ['results' => 0, 'samples' => 0, 'sites' => 0, 'below_limit' => 0, 'excluded_sites' => 0, 'excluded_results' => 0, 'without_depth' => 0, 'other_unit' => 0, 'controls' => $filters['index_id'] === null ? $this->controls($projectId, $filters) : 0, 'qc_failed' => 0];
        $excluded = array_column($filters['excluded'], 'reason', 'site_id');
        $gone = [];
        $samples = [];
        $found = ['depths' => [], 'methods' => [], 'dates' => [], 'references' => []];
        $deep = $filters['depth_from'] !== null || $filters['depth_to'] !== null;

        foreach ($rows as $row) {
            $date = substr($row->collection_date, 0, 10);
            $depth = AnalysisFilters::metres($row->sample_depth, $row->depth_unit);
            if (! AnalysisFilters::takes($filters, $date, $depth)) {
                $counts['without_depth'] += (int) ($deep && $depth === null);

                continue;
            }
            if (isset($excluded[$row->site_id])) {
                $counts['excluded_results']++;
                $gone[$row->site_id] = true;

                continue;
            }
            $below = $filters['index_id'] === null && $row->value === null;
            $reported = $below ? $row->detection_limit : $row->value;
            $value = match (true) {
                $reported === null => null,
                $filters['index_id'] !== null => (float) $reported,
                default => Concentrations::convert(UnitConverter::text($reported), $row->unit, $medium),
            };
            $value = $value !== null && $below ? $value * self::BELOW[$filters['below_limit']] : $value;
            if ($value === null) {
                $counts['other_unit']++;

                continue;
            }
            $counts['results']++;
            $counts['below_limit'] += (int) $below;
            $found['depths'][(string) ($depth ?? 'none')] = $depth;
            $found['methods'][$row->method ?? ''] = $row->method;
            $found['references'][$row->reference ?? ''] = true;
            $found['dates'][$date] = true;
            $sample = &$samples[$combine ? "{$row->longitude},{$row->latitude}" : $row->site_id][$row->sample_id];
            $sample ??= ['date' => $date, 'values' => [], 'below' => false, 'site' => $row];
            $sample['values'][] = [(int) $row->id, $value, $below];
            $sample['below'] = $sample['below'] || $below;
            unset($sample);
        }
        $sites = array_map(fn (array $of) => $this->site(array_values($of), $filters['site_value']), array_values($samples));
        count($sites) <= config('spatial.limits.points') || throw ApiException::unprocessable('There are '.number_format(count($sites)).' sites. The limit is '.number_format(config('spatial.limits.points')).'. Choose a shorter period or a sampling plan.');
        usort($sites, fn (array $a, array $b) => $a['id'] <=> $b['id']);
        $counts = [...$counts, 'samples' => array_sum(array_map(count(...), $samples)), 'sites' => count($sites), 'excluded_sites' => count($gone), 'qc_failed' => $this->failedChecks($sites)];
        ksort($found['dates']);
        $dates = array_keys($found['dates']);

        return [
            'sites' => $sites, 'counts' => $counts, 'unit' => $filters['index_id'] === null ? Concentrations::UNIT[$medium] : null,
            'mixes' => $this->mixes($filters, $medium, $found, $dates), 'notes' => $this->notes($counts, $filters, $deep), 'outliers' => self::outliers($sites),
            'found' => ['dates' => $dates === [] ? null : [$dates[0], end($dates)], 'depths' => array_values(array_filter($found['depths'], fn ($d) => $d !== null)), 'methods' => array_values(array_filter($found['methods']))],
        ];
    }

    private function measurements(int $projectId, array $filters): Collection
    {
        return $this->placed(Measurement::query(), 'measurements', $projectId, $filters)
            ->leftJoin('analytical_methods', 'analytical_methods.id', '=', 'measurements.analytical_method_id')
            ->tap(fn (Builder $q) => $this->chosen($q, $filters))
            ->whereNotIn('measurements.id', $this->controlled())
            ->toBase()->get([...self::PLACE, 'measurements.id', 'measurements.sample_id', 'measurements.measured_value as value', 'measurements.unit', 'measurements.detection_limit', 'analytical_methods.name as method']);
    }

    /** @param  Builder<Measurement>  $query */
    private function chosen(Builder $query, array $filters): void
    {
        $query->where('measurements.heavy_metal_id', $filters['metal_id'])
            ->whereIn('measurements.validation_status', $filters['status'] === 'approved' ? ['approved'] : ['approved', 'pending'])
            ->when($filters['method_id'], fn (Builder $q, int $id) => $q->where('measurements.analytical_method_id', $id));
    }

    /** @return Builder<QAQCRecord> */
    private function controlled(): Builder
    {
        return QAQCRecord::query()->whereNotNull('measurement_id')->whereIn('record_type', self::CONTROLS)->select('measurement_id');
    }

    private function controls(int $projectId, array $filters): int
    {
        return $this->placed(Measurement::query(), 'measurements', $projectId, $filters)->tap(fn (Builder $q) => $this->chosen($q, $filters))->whereIn('measurements.id', $this->controlled())->count();
    }

    /** The newest result of each sample for each reference. */
    private function indices(int $projectId, array $filters): Collection
    {
        PollutionIndex::query()->findOrFail($filters['index_id']);

        return $this->placed(IndexResult::query(), 'index_results', $projectId, $filters)
            ->where('index_results.pollution_index_id', $filters['index_id'])->where('index_results.calculation_status', 'completed')
            ->toBase()->get([...self::PLACE, 'index_results.id', 'index_results.sample_id', 'index_results.result_value as value', 'index_results.calculation_metadata'])
            ->map(function (object $row) {
                $made = json_decode($row->calculation_metadata ?? '{}', true);
                $row->metal = $made['metal'] ?? null;
                $row->reference = $made['standard'] ?? null;

                return $row;
            })
            ->filter(fn (object $row) => $row->metal === $filters['index_metal'])
            ->each(fn (object $row) => $row->method = null)
            ->keyBy(fn (object $row) => "{$row->sample_id}|{$row->reference}")->values();
    }

    private const PLACE = ['samples.collection_date', 'samples.sample_depth', 'samples.depth_unit', 'sampling_sites.id as site_id', 'sampling_sites.site_code', 'sampling_sites.site_name', 'sampling_sites.latitude', 'sampling_sites.longitude'];

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function placed(Builder $query, string $table, int $projectId, array $filters): Builder
    {
        return $query->join('samples', 'samples.id', '=', "{$table}.sample_id")->join('sampling_sites', 'sampling_sites.id', '=', 'samples.sampling_site_id')
            ->where('samples.project_id', $projectId)->where('samples.sample_type', $filters['environment'])->where('samples.qc_kind', QcKind::Normal)->whereNull('samples.deleted_at')->whereNull('sampling_sites.deleted_at')
            ->when($filters['from'], fn (Builder $q, string $day) => $q->where('samples.collection_date', '>=', $day))
            ->when($filters['to'], fn (Builder $q, string $day) => $q->where('samples.collection_date', '<', date('Y-m-d', strtotime("{$day} +1 day"))))
            ->when($filters['plan_id'], fn (Builder $q, int $id) => $q->whereIn('sampling_sites.id', SamplingPlanPoint::query()->where('sampling_plan_id', $id)->whereNotNull('sampling_site_id')->select('sampling_site_id')))
            ->orderBy("{$table}.id");
    }

    /** @param  list<array<string, mixed>>  $samples */
    private function site(array $samples, string $rule): array
    {
        $values = array_map(fn (array $s) => array_sum(array_column($s['values'], 1)) / count($s['values']), $samples);
        $last = max(array_column($samples, 'date'));
        $used = match ($rule) {
            'latest' => array_filter($samples, fn (array $s) => $s['date'] === $last),
            'maximum' => array_intersect_key($samples, array_filter($values, fn (float $v) => $v === max($values))),
            default => $samples,
        };
        $of = array_intersect_key($values, $used);
        $names = $ids = [];
        foreach ($samples as $sample) {
            $names[$sample['site']->site_id] = $sample['site']->site_name;
        }
        ksort($names);
        $place = $samples[0]['site'];
        $series = array_map(fn (array $s, float $v) => [$s['date'], self::round($v), $s['below']], $samples, $values);
        usort($series, fn (array $a, array $b) => $a[0] <=> $b[0]);
        foreach ($samples as $sample) {
            array_push($ids, ...array_map(fn (array $r) => [$r[0], self::round($r[1]), $r[2]], $sample['values']));
        }
        sort($ids);

        return [
            'id' => array_key_first($names), 'site_ids' => array_keys($names), 'name' => implode(' + ', $names), 'code' => count($names) === 1 ? $place->site_code : null, 'lng' => (float) $place->longitude, 'lat' => (float) $place->latitude,
            'value' => self::round($rule === 'median' ? self::median(array_values($of)) : array_sum($of) / count($of)), 'below' => in_array(true, array_column($used, 'below'), true),
            'n' => count($samples), 'date' => $last, 'series' => $series, 'results' => $ids,
        ];
    }

    private static function median(array $values): float
    {
        sort($values);
        $half = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$half] : ($values[$half - 1] + $values[$half]) / 2;
    }

    /** 0.1 + 0.2 stays 0.3: ten digits are more than any laboratory reports. */
    private static function round(float $value): float
    {
        return (float) sprintf('%.10g', $value);
    }

    private function failedChecks(array $sites): int
    {
        $ids = array_merge([], ...array_map(fn (array $s) => array_column($s['results'], 0), $sites));

        return QAQCRecord::query()->where('result_status', QaqcResultStatus::Fail)->whereNotNull('measurement_id')->distinct()->pluck('measurement_id')->intersect($ids)->count();
    }

    /** Sites outside the fences of Tukey, 1.5 times the interquartile range. They are shown, never removed. @return list<int> */
    private static function outliers(array $sites): array
    {
        $values = array_column($sites, 'value');
        if (count($values) < 4) {
            return [];
        }
        sort($values);
        $at = function (float $p) use ($values) {
            $i = $p * (count($values) - 1);

            return $values[(int) floor($i)] + ($i - floor($i)) * ($values[(int) ceil($i)] - $values[(int) floor($i)]);
        };
        [$q1, $q3] = [$at(0.25), $at(0.75)];
        $reach = 1.5 * ($q3 - $q1);

        return array_values(array_column(array_filter($sites, fn (array $s) => $s['value'] < $q1 - $reach || $s['value'] > $q3 + $reach), 'id'));
    }

    /** What is thrown together, and needs the agreement of the person. @return list<array{code: string, message: string}> */
    private function mixes(array $filters, string $medium, array $found, array $dates): array
    {
        $mixes = [];
        if ($dates !== [] && $medium === 'water' && $filters['index_id'] === null) {
            $mixes[] = ['code' => 'fraction', 'message' => 'It is not recorded whether these water results are dissolved or total concentrations. Use them together only if you know that they are the same.'];
        }
        if (count($found['depths']) > 1) {
            $depths = array_filter($found['depths'], fn ($d) => $d !== null);
            $mixes[] = ['code' => 'depths', 'message' => 'These samples come from different depths ('.min($depths).' to '.max($depths).' m'.(count($depths) < count($found['depths']) ? ', and some without a depth' : '').').'];
        }
        if (count($found['methods']) > 1) {
            $mixes[] = ['code' => 'methods', 'message' => 'These results were measured with different methods: '.implode(', ', array_map(fn ($m) => $m ?? 'not recorded', array_values($found['methods']))).'.'];
        }
        if (count($found['references']) > 1) {
            $mixes[] = ['code' => 'references', 'message' => 'These index values were calculated with different reference values: '.implode(', ', array_map(fn ($r) => $r === '' ? 'not recorded' : $r, array_keys($found['references']))).'.'];
        }
        $months = array_unique(array_map(fn (string $d) => (int) substr($d, 5, 2), $dates));
        $seasons = array_keys(array_filter(config('spatial.seasons'), fn (array $of) => array_intersect($of, $months) !== []));
        if (count($seasons) > 1) {
            $mixes[] = ['code' => 'seasons', 'message' => 'These samples were taken in different seasons: '.implode(', ', $seasons).'.'];
        }

        return $mixes;
    }

    /** @return list<string> */
    private function notes(array $counts, array $filters, bool $deep): array
    {
        $many = fn (int $n, string $one, string $more) => $n === 1 ? "1 {$one}" : number_format($n)." {$more}";
        $how = ['half' => 'half of the detection limit', 'sqrt2' => 'the detection limit divided by √2', 'limit' => 'the detection limit'][$filters['below_limit']];
        $share = $counts['results'] === 0 ? 0 : $counts['below_limit'] / $counts['results'];

        return array_values(array_filter([
            $filters['status'] === 'preliminary' ? 'Preliminary: this uses results that are not approved yet.' : null,
            $counts['below_limit'] > 0 ? $many($counts['below_limit'], 'result is', 'results are').' below the detection limit ('.round(100 * $share).' %) and counted as '.$how.'.' : null,
            $share >= config('spatial.many_below_limit') ? 'Much of this data is below the detection limit, so means, classes and maps depend on the chosen replacement.' : null,
            $counts['other_unit'] > 0 ? $many($counts['other_unit'], 'result is', 'results are').' not used: the unit cannot be converted for this environment.' : null,
            $counts['excluded_sites'] > 0 ? $many($counts['excluded_sites'], 'site was', 'sites were').' excluded by hand, with a reason.' : null,
            $counts['controls'] > 0 ? $many($counts['controls'], 'quality control measurement is', 'quality control measurements are').' not counted as results.' : null,
            $deep && $counts['without_depth'] > 0 ? $many($counts['without_depth'], 'result is', 'results are').' not used: the sample has no depth.' : null,
            $counts['qc_failed'] > 0 ? $many($counts['qc_failed'], 'result has', 'results have').' a failed quality control check.' : null,
        ]));
    }
}
