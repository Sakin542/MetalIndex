<?php

namespace App\Services\Spatial;

use App\Enums\EnvironmentalMedium;
use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Models\PollutionIndex;
use App\Models\StandardLimit;
use App\Services\Research\Concentrations;
use App\Services\Research\IndexCalculator;
use Illuminate\Database\Eloquent\Builder;

/** Limits for maps: from the standards, the classes of an index, or set by the person with a reason. Never invented here. */
class SpatialLimits
{
    /** Those of the standards that were made for this metal and environment. @return list<array<string, mixed>> */
    public function options(int $metalId, SampleType $environment): array
    {
        return $this->matching($metalId, $environment)->get()->map(fn (StandardLimit $limit) => $this->row($limit, $environment))->filter()->sortBy('value')->values()->all();
    }

    /** @return Builder<StandardLimit> */
    private function matching(int $metalId, SampleType $environment): Builder
    {
        $medium = $environment->medium();
        $media = $medium === EnvironmentalMedium::Water ? [$medium] : [$medium, EnvironmentalMedium::Solid];

        return StandardLimit::query()->with('standard')->where('heavy_metal_id', $metalId)->whereNotNull('limit_value')
            // Without a sample type the limit is for the whole medium, e.g. soil and sediment.
            ->where(fn (Builder $q) => $q->where('sample_type', $environment)->orWhere(fn (Builder $any) => $any->whereNull('sample_type')->whereIn('environmental_medium', $media)));
    }

    private function row(StandardLimit $limit, SampleType $environment): ?array
    {
        $medium = $environment->medium() === EnvironmentalMedium::Water ? 'water' : 'solid';
        $value = Concentrations::convert((float) $limit->limit_value, $limit->unit, $medium);

        return $value === null ? null : [
            'id' => $limit->id, 'value' => (float) sprintf('%.10g', $value), 'unit' => Concentrations::UNIT[$medium], 'standard' => $limit->standard->name, 'authority' => $limit->standard->issuing_authority,
            'version' => $limit->standard->version ?? ($limit->standard->publication_year === null ? null : (string) $limit->standard->publication_year), 'environment' => $limit->sample_type?->label() ?? $limit->environmental_medium->label(),
            'published' => (float) $limit->limit_value.' '.$limit->unit, 'notes' => $limit->notes, 'source' => $limit->source_reference ?? $limit->standard->reference_document,
        ];
    }

    /**
     * The numbers behind the saved choice, with all that is needed to explain them.
     *
     * @param  array<string, mixed>|null  $choice  settings.limit
     * @param  array<string, mixed>  $filters
     * @return array{from: string, values: list<float>, labels: list<string>, rows: list<array<string, mixed>>, reason?: string, source?: string}|null
     */
    public function resolve(?array $choice, array $filters): ?array
    {
        if ($choice === null) {
            return null;
        }
        $environment = SampleType::from($filters['environment']);
        if ($choice['from'] === 'custom') {
            $values = array_map(floatval(...), $choice['values']);
            sort($values);

            return ['from' => 'custom', 'values' => $values, 'labels' => self::steps($values), 'rows' => [], 'reason' => $choice['reason'], 'source' => $choice['source']];
        }
        if ($choice['from'] === 'index') {
            $code = $filters['index_id'] === null ? null : PollutionIndex::query()->whereKey($filters['index_id'])->value('code');
            [$names, $ends] = IndexCalculator::CLASSES[$code] ?? throw ApiException::unprocessable('This analysis does not use an index with classes. Choose other limits.');

            return ['from' => 'index', 'values' => array_map(floatval(...), $ends), 'labels' => $names, 'rows' => []];
        }
        $filters['metal_id'] === null && throw ApiException::unprocessable('Limits of a standard are concentrations. For an index use its classes.');
        $rows = $this->matching($filters['metal_id'], $environment)->whereKey($choice['ids'])->get()->map(fn (StandardLimit $limit) => $this->row($limit, $environment))->filter()->sortBy('value')->values()->all();
        count($rows) === count($choice['ids']) || throw ApiException::unprocessable('No limit of the chosen standard fits this metal and environment.');
        $values = array_values(array_unique(array_column($rows, 'value')));

        return ['from' => 'standard', 'values' => $values, 'labels' => self::steps($values), 'rows' => $rows];
    }

    /** Neutral names: they say where a value lies, not what it means for health. @param  list<float>  $values  @return list<string> */
    private static function steps(array $values): array
    {
        $labels = ['Up to '.$values[0]];
        foreach (array_slice($values, 1) as $i => $value) {
            $labels[] = "Above {$values[$i]}, up to {$value}";
        }
        $labels[] = 'Above '.end($values);

        return $labels;
    }
}
