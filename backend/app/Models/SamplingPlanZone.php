<?php

namespace App\Models;

use App\Enums\ExclusionReason;
use App\Models\Concerns\PartOfSamplingPlan;
use Illuminate\Database\Eloquent\Model;

/** A stratum, or a zone where no sample can be taken. */
class SamplingPlanZone extends Model
{
    use PartOfSamplingPlan;

    protected $fillable = ['sampling_plan_id', 'kind', 'name', 'reason', 'weight', 'position', 'geometry'];

    protected function casts(): array
    {
        return ['geometry' => 'array', 'weight' => 'float', 'reason' => ExclusionReason::class];
    }
}
