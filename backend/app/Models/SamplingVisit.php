<?php

namespace App\Models;

use App\Enums\VisitStatus;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\PartOfSamplingPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A planned visit to the field, of one or more whole days. */
class SamplingVisit extends Model
{
    use HasVersion, PartOfSamplingPlan;

    protected $fillable = ['sampling_plan_id', 'series', 'series_position', 'every', 'start_date', 'end_date', 'status', 'status_reason', 'point_ids', 'equipment', 'notes'];

    protected $attributes = ['status' => 'planned', 'every' => 'once', 'series_position' => 0, 'version' => 1];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'status' => VisitStatus::class, 'point_ids' => 'array', 'equipment' => 'array', 'version' => 'integer', 'series_position' => 'integer'];
    }

    /** @return HasMany<SamplingVisitMember, $this> */
    public function team(): HasMany
    {
        return $this->hasMany(SamplingVisitMember::class)->orderByDesc('is_leader')->orderBy('id');
    }

    /** Worked out, not stored: "today" is the day where the organization is. */
    public function isOverdue(string $today): bool
    {
        return in_array($this->status, VisitStatus::open(), true) && $this->end_date->toDateString() < $today;
    }
}
