<?php

namespace App\Support\Spatial;

use App\Enums\SampleType;
use App\Rules\MetalChoice;
use Illuminate\Validation\Rule;

/** Which results an analysis uses. One environment only: water, soil and sediment never mix. */
final class AnalysisFilters
{
    /** What can be mixed only after the person has agreed: code => question. */
    public const MIXES = ['fraction', 'depths', 'methods', 'seasons', 'references'];

    private const DEFAULTS = [
        'metal_id' => null, 'index_id' => null, 'index_metal' => null, 'depth_from' => null, 'depth_to' => null, 'from' => null, 'to' => null, 'months' => [], 'plan_id' => null, 'method_id' => null,
        'status' => 'approved', 'site_value' => 'latest', 'below_limit' => 'half', 'accepted' => [], 'excluded' => [],
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'filters' => ['required', 'array:environment,'.implode(',', array_keys(self::DEFAULTS))],
            'filters.environment' => ['required', Rule::enum(SampleType::class)->except([SampleType::Other])],
            'filters.metal_id' => ['nullable', 'required_without:filters.index_id', 'prohibits:filters.index_id', 'integer', MetalChoice::any()],
            'filters.index_id' => ['nullable', 'integer'],
            'filters.index_metal' => ['nullable', 'string', 'max:30'],
            'filters.depth_from' => ['nullable', 'numeric', 'between:0,1000'],
            'filters.depth_to' => ['nullable', 'numeric', 'between:0,1000', 'gte:filters.depth_from'],
            'filters.from' => ['nullable', 'date_format:Y-m-d'],
            'filters.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.from'],
            'filters.months' => ['nullable', 'array', 'list', 'max:12'], 'filters.months.*' => ['integer', 'between:1,12', 'distinct'],
            'filters.plan_id' => ['nullable', 'integer'],
            'filters.method_id' => ['nullable', 'integer'],
            'filters.status' => ['nullable', Rule::in(['approved', 'preliminary'])],
            'filters.site_value' => ['nullable', Rule::in(['latest', 'mean', 'median', 'maximum'])],
            'filters.below_limit' => ['nullable', Rule::in(['half', 'sqrt2', 'limit'])],
            'filters.accepted' => ['nullable', 'array', 'list'], 'filters.accepted.*' => [Rule::in(self::MIXES), 'distinct'],
            'filters.excluded' => ['nullable', 'array', 'list', 'max:500'], 'filters.excluded.*' => ['array:site_id,reason'],
            'filters.excluded.*.site_id' => ['required', 'integer', 'distinct'], 'filters.excluded.*.reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** All keys, in one order and type, so the same choice is always saved the same way. @param  array<string, mixed>  $given */
    public static function clean(array $given): array
    {
        $filters = [...self::DEFAULTS, ...array_filter(array_intersect_key($given, self::DEFAULTS), fn ($v) => $v !== null)];
        foreach (['metal_id', 'index_id', 'plan_id', 'method_id'] as $key) {
            $filters[$key] = $filters[$key] === null ? null : (int) $filters[$key];
        }
        foreach (['depth_from', 'depth_to'] as $key) {
            $filters[$key] = $filters[$key] === null ? null : (float) $filters[$key];
        }
        $filters['months'] = array_map(intval(...), $filters['months']);
        sort($filters['months']);
        sort($filters['accepted']);
        $filters['excluded'] = array_map(fn (array $row) => ['site_id' => (int) $row['site_id'], 'reason' => trim($row['reason'])], $filters['excluded']);
        usort($filters['excluded'], fn (array $a, array $b) => $a['site_id'] <=> $b['site_id']);

        return ['environment' => $given['environment'], ...$filters];
    }

    /** Whether a sample of this day and depth (metres) is used. @param  array<string, mixed>  $filters */
    public static function takes(array $filters, string $date, ?float $depth): bool
    {
        $deep = $filters['depth_from'] !== null || $filters['depth_to'] !== null;

        return ($filters['from'] === null || $date >= $filters['from'])
            && ($filters['to'] === null || $date <= $filters['to'])
            && ($filters['months'] === [] || in_array((int) substr($date, 5, 2), $filters['months'], true))
            && (! $deep || ($depth !== null && $depth >= ($filters['depth_from'] ?? 0) && $depth <= ($filters['depth_to'] ?? INF)));
    }

    public static function metres(mixed $depth, ?string $unit): ?float
    {
        return $depth === null ? null : round((float) $depth / ($unit === 'cm' ? 100 : 1), 5);
    }
}
