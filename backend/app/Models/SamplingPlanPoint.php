<?php

namespace App\Models;

use App\Enums\PlanPointStatus;
use App\Enums\PointOrigin;
use App\Models\Concerns\PartOfSamplingPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One place of a plan: where it was suggested, where it is now, and what was decided about it. */
class SamplingPlanPoint extends Model
{
    use PartOfSamplingPlan;

    protected $fillable = [
        'sampling_plan_id', 'label', 'latitude', 'longitude', 'original_latitude', 'original_longitude', 'stratum', 'origin', 'reason',
        'status', 'decision_reason', 'decided_by', 'decided_at', 'is_background', 'replaces_point_id', 'sampling_site_id',
    ];

    protected $attributes = ['status' => 'suggested', 'is_background' => false];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'original_latitude' => 'decimal:7', 'original_longitude' => 'decimal:7',
            'origin' => PointOrigin::class, 'status' => PlanPointStatus::class, 'decided_at' => 'datetime', 'is_background' => 'boolean',
        ];
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function samplingSite(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class);
    }

    /** @return BelongsTo<self, $this> */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_point_id');
    }

    public function moved(): bool
    {
        return $this->latitude !== $this->original_latitude || $this->longitude !== $this->original_longitude;
    }

    /** @param  Builder<self>  $query */
    public function scopeUsed(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), PlanPointStatus::used());
    }

    /**
     * Many points at once, without an event for each. The plan was read and checked before,
     * so the organization is taken from it.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function insertFor(SamplingPlan $plan, array $rows): void
    {
        $same = ['organization_id' => $plan->organization_id, 'sampling_plan_id' => $plan->id, 'created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk($rows, 500) as $chunk) {
            self::query()->insert(array_map(fn (array $row) => [...array_diff_key($row, ['id' => 0]), ...$same], $chunk));
        }
    }

    protected function tenantParents(): array
    {
        return ['sampling_plan_id' => SamplingPlan::class, 'sampling_site_id' => SamplingSite::class, 'replaces_point_id' => self::class];
    }
}
