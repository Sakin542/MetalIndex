<?php

namespace App\Services\Research;

use App\Enums\AnalysisStatus;
use App\Enums\AnalysisType;
use App\Exceptions\ApiException;
use App\Models\Analysis;
use App\Models\AnalysisVersion;
use App\Models\IndexResult;
use App\Models\PollutionIndex;
use App\Models\Standard;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Runs an analysis with its saved parameters. Every run is a new version; old ones stay. */
class AnalysisRunner
{
    public function __construct(private readonly Concentrations $concentrations) {}

    public function run(Analysis $analysis, User $user): AnalysisVersion
    {
        $parameters = $analysis->analysis_parameters;
        $medium = $parameters['medium'];
        $rows = $this->concentrations->approved($user, $medium, $analysis->project_id, $parameters['metal'] ?? null);
        $standard = isset($parameters['standard_id']) ? Standard::query()->findOrFail($parameters['standard_id']) : null;

        $output = match ($analysis->analysis_type) {
            AnalysisType::DescriptiveStatistics => Statistics::describe($rows, $parameters['group_by'] ?? 'none'),
            AnalysisType::Correlation => Statistics::correlation($rows),
            AnalysisType::Trend => Statistics::trend($rows),
            AnalysisType::Regression => Statistics::trend($rows, $parameters['horizon_days']),
            AnalysisType::Spatial => $this->spatial($user, $medium, $parameters['metal'], $analysis->project_id),
            AnalysisType::PollutionIndex => $this->indices($rows, $medium, $standard),
            default => throw ApiException::unprocessable('This kind of analysis cannot be run here.'),
        };
        if ($output === null) {
            throw ApiException::unprocessable($analysis->analysis_type === AnalysisType::PollutionIndex
                ? 'There are no approved results for metals of this reference in this project.'
                : 'There are not enough approved results in this project for this calculation.');
        }

        return DB::transaction(function () use ($analysis, $user, $parameters, $rows, $output, $standard) {
            $analysis->fill(['status' => AnalysisStatus::Completed, 'started_at' => now(), 'completed_at' => now()])->save();
            $version = AnalysisVersion::query()->create([
                'analysis_id' => $analysis->id, 'version_number' => $analysis->nextVersionNumber(), 'parameters' => $parameters, 'methodology_version' => IndexCalculator::VERSION,
                'input_snapshot' => ['measurement_ids' => $rows->pluck('id')->all()], 'output_snapshot' => ['unit' => Concentrations::UNIT[$parameters['medium']], 'inputs' => $rows->count(), ...$output],
                'created_by' => $user->id,
            ]);
            if ($analysis->analysis_type === AnalysisType::PollutionIndex) {
                $this->saveIndices($analysis, $version, $output['results'], $standard, $user);
            }

            return $version;
        });
    }

    private function spatial(User $user, string $medium, string $metal, int $projectId): ?array
    {
        $map = $this->concentrations->bySite($user, $medium, $metal, $projectId);
        if ($map['sites'] === []) {
            return null;
        }
        $summary = Statistics::summary(array_column($map['sites'], 'mean'));
        // A hotspot is a site whose mean is more than one standard deviation above the mean of all sites.
        $line = $summary['sd'] === null ? null : $summary['mean'] + $summary['sd'];

        return [...$map, 'summary' => $summary, 'hotspots' => $line === null ? [] : array_values(array_column(array_filter($map['sites'], fn (array $s) => $s['mean'] > $line), 'site'))];
    }

    /** One set of indices for every sample; replicates are averaged first. */
    private function indices(Collection $rows, string $medium, Standard $standard): ?array
    {
        $limits = $this->concentrations->limits($standard, $medium);
        $results = $without = $forms = [];

        foreach ($rows->groupBy('sample_id') as $sample) {
            $values = $sample->groupBy('metal')->map(fn (Collection $g) => $g->avg('value'))->all();
            $without += array_fill_keys(array_keys(array_diff_key($values, $limits)), true);
            // A form is part of its total: where both have a value and a reference, only the total counts.
            foreach ($sample->unique('metal') as $row) {
                if ($row['total'] !== null && isset($values[$row['total']], $limits[$row['total']], $limits[$row['metal']])) {
                    unset($values[$row['metal']]);
                    $forms[$row['metal']] = true;
                }
            }
            foreach (IndexCalculator::calculate($medium, $values, $limits) as $result) {
                $results[] = [...$result, 'sample_id' => $sample[0]['sample_id'], 'sample' => $sample[0]['sample'], 'site_id' => $sample[0]['site_id'], 'site' => $sample[0]['site'],
                    'inputs' => array_intersect_key($values, array_flip($result['metals']))];
            }
        }

        return $results === [] ? null : ['reference' => $standard->name, 'results' => $results, 'without_reference' => array_keys($without), 'counted_in_total' => array_keys($forms)];
    }

    /** @param  list<array<string, mixed>>  $results */
    private function saveIndices(Analysis $analysis, AnalysisVersion $version, array $results, Standard $standard, User $user): void
    {
        foreach ($analysis->indexResults()->where('calculation_status', 'completed')->get() as $old) {
            $old->update(['calculation_status' => 'superseded']);
        }
        $catalogue = PollutionIndex::query()->whereNull('organization_id')->active()->pluck('id', 'code');

        foreach ($results as $r) {
            if (! isset($catalogue[$r['code']])) {
                continue;
            }
            IndexResult::query()->create([
                'analysis_id' => $analysis->id, 'pollution_index_id' => $catalogue[$r['code']], 'sampling_site_id' => $r['site_id'], 'sample_id' => $r['sample_id'],
                'result_value' => number_format($r['value'], 10, '.', ''), 'classification' => $r['class'], 'methodology_version' => IndexCalculator::VERSION, 'calculated_at' => now(), 'calculated_by' => $user->id,
                'calculation_metadata' => ['metal' => $r['metal'], 'metals' => $r['metals'], 'inputs' => $r['inputs'], 'standard_id' => $standard->id, 'standard' => $standard->name, 'version' => $version->version_number],
            ]);
        }
    }
}
