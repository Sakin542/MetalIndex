<?php

namespace App\Services\Spatial;

use App\Enums\QcKind;
use App\Enums\SampleType;
use App\Enums\SpatialKind;
use App\Enums\ValidationStatus;
use App\Models\AnalyticalMethod;
use App\Models\HeavyMetal;
use App\Models\IndexResult;
use App\Models\Measurement;
use App\Models\PollutionIndex;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\SamplingPlan;
use App\Services\Research\IndexCalculator;
use App\Support\Spatial\AnalysisSettings;
use Illuminate\Database\Eloquent\Builder;

/** What the form for a new analysis offers: only what this project really has. */
class SpatialOptions
{
    public function __construct(private readonly SpatialLimits $limits, private readonly SpatialShapes $shapes) {}

    /** @param  bool  $internal  With results that nobody approved yet @return array<string, mixed> */
    public function of(Project $project, ?SampleType $environment, ?int $metal, bool $internal): array
    {
        $statuses = $internal ? [ValidationStatus::Approved, ValidationStatus::Pending] : [ValidationStatus::Approved];
        $everywhere = fn (Builder $q) => $q->where('samples.project_id', $project->id)->where('samples.qc_kind', QcKind::Normal)->whereNull('samples.deleted_at');
        $inProject = fn (Builder $q) => $everywhere($q)->when($environment, fn (Builder $q) => $q->where('samples.sample_type', $environment));
        $results = fn (callable $where) => $where(Measurement::query()->join('samples', 'samples.id', '=', 'measurements.sample_id'))->whereIn('measurements.validation_status', $statuses);
        $measured = $results($inProject);
        // All environments stay in the list, so that another one can be chosen; the rest follows the chosen one.
        $all = $results($everywhere)->toBase()->groupBy('samples.sample_type', 'measurements.heavy_metal_id')->selectRaw("samples.sample_type, measurements.heavy_metal_id, SUM(CASE WHEN measurements.validation_status = 'approved' THEN 1 ELSE 0 END) AS approved, COUNT(*) AS n")->get();
        $counts = $environment === null ? $all : $all->where('sample_type', $environment->value);
        $metals = HeavyMetal::query()->whereKey($counts->pluck('heavy_metal_id')->unique())->orderBy('symbol')->get(['id', 'symbol', 'name']);
        $days = (clone $measured)->toBase()->selectRaw('MIN(samples.collection_date) AS first, MAX(samples.collection_date) AS last')->first();

        return [
            'environments' => $all->groupBy('sample_type')->map(fn ($rows, string $type) => ['value' => $type, 'label' => SampleType::from($type)->label(), 'surface' => in_array(SampleType::from($type), AnalysisSettings::SURFACES, true)])->values()->all(),
            'metals' => $metals->map(fn (HeavyMetal $m) => [...$m->only(['id', 'symbol', 'name']), 'approved' => (int) $counts->where('heavy_metal_id', $m->id)->sum('approved'), 'pending' => (int) ($counts->where('heavy_metal_id', $m->id)->sum('n') - $counts->where('heavy_metal_id', $m->id)->sum('approved'))])->all(),
            'indices' => $this->indices($inProject),
            'methods' => AnalyticalMethod::query()->whereIn('id', (clone $measured)->when($metal, fn ($q) => $q->where('measurements.heavy_metal_id', $metal))->select('measurements.analytical_method_id'))->orderBy('name')->get(['id', 'name'])->all(),
            'dates' => $days?->first === null ? null : [substr($days->first, 0, 10), substr($days->last, 0, 10)],
            'plans' => SamplingPlan::query()->where('project_id', $project->id)->whereHas('points', fn ($q) => $q->whereNotNull('sampling_site_id'))->latest('id')->get(['id', 'name', 'version_number'])->map->only(['id', 'name', 'version_number'])->all(),
            'layers' => $this->shapes->options($project->id), 'limits' => $metal === null || $environment === null ? [] : $this->limits->options($metal, $environment),
            'seasons' => config('spatial.seasons'), 'has_area' => ProjectStudyArea::query()->where('project_id', $project->id)->whereNotNull('boundary')->exists(), 'may_preview' => $internal,
            'kinds' => array_map(fn (SpatialKind $kind) => ['value' => $kind->value, 'label' => $kind->label(), 'surface' => $kind->hasSurface(), 'defaults' => AnalysisSettings::defaults($kind)], SpatialKind::cases()),
            'limits_of_use' => ['points' => config('spatial.limits.points'), 'cells' => config('spatial.limits.cells'), 'least_sites' => config('spatial.least_sites')],
        ];
    }

    /** Indices with values in this project; those of one metal once for each metal. @return list<array<string, mixed>> */
    private function indices(callable $inProject): array
    {
        $rows = $inProject(IndexResult::query()->join('samples', 'samples.id', '=', 'index_results.sample_id'))->where('index_results.calculation_status', 'completed')
            ->toBase()->selectRaw('index_results.pollution_index_id AS id, index_results.calculation_metadata')->get()
            ->map(fn (object $row) => [$row->id, json_decode($row->calculation_metadata ?? '{}', true)['metal'] ?? null])->unique(fn (array $pair) => json_encode($pair));
        $indices = PollutionIndex::query()->findMany($rows->pluck(0)->unique())->keyBy('id');

        return $rows->filter(fn (array $pair) => isset($indices[$pair[0]]))->map(fn (array $pair) => [
            'id' => $pair[0], 'metal' => $pair[1], 'code' => $indices[$pair[0]]->code, 'name' => $indices[$pair[0]]->name.($pair[1] === null ? '' : " of {$pair[1]}"), 'has_classes' => isset(IndexCalculator::CLASSES[$indices[$pair[0]]->code]),
        ])->sortBy('name')->values()->all();
    }
}
