<?php

namespace App\Services\Laboratory;

use App\Enums\SampleType;
use App\Models\MethodPerformance;
use App\Models\StandardLimit;
use App\Services\Spatial\SpatialLimits;
use App\Services\Units\UnitConverter;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/** Whether a method can measure low enough for the limits that are stored here. */
class LimitComparison
{
    /** @var array<string, Collection<int, StandardLimit>> */
    private array $limits = [];

    public function __construct(private readonly SpatialLimits $stored) {}

    /**
     * state: low_enough, too_high, not_set (no quantification limit), no_limit, or not_comparable.
     *
     * @return array{state: string, limits: list<array<string, mixed>>}
     */
    public function of(MethodPerformance $p): array
    {
        $type = $p->sample_type instanceof SampleType ? $p->sample_type : SampleType::from($p->sample_type);
        $limits = $this->limits["{$p->heavy_metal_id}|{$type->value}"] ??= $this->stored->matching($p->heavy_metal_id, $type)->get();
        if ($limits->isEmpty()) {
            return ['state' => 'no_limit', 'limits' => []];
        }
        if ($p->quantification_limit === null) {
            return ['state' => 'not_set', 'limits' => []];
        }
        $rows = $limits->map(function (StandardLimit $limit) use ($p) {
            // Limits for soil rarely say dry or wet, so only dry weight is compared with them.
            $value = $p->basis === 'wet' ? null : UnitConverter::tryConvert($limit->limit_value, $limit->unit, $p->unit);

            return ['standard' => $limit->standard->name, 'limit' => UnitConverter::text($limit->limit_value).' '.$limit->unit, 'limit_in_unit' => $value === null ? null : "{$value} {$p->unit}",
                'low_enough' => $value === null ? null : BigDecimal::of($p->quantification_limit)->isLessThanOrEqualTo($value)];
        });

        return ['state' => match (true) {
            $rows->contains('low_enough', false) => 'too_high', $rows->contains('low_enough', null) => 'not_comparable', default => 'low_enough',
        }, 'limits' => $rows->values()->all()];
    }
}
