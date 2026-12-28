<?php

namespace App\Models;

use App\Models\Concerns\PartOfSamplingPlan;
use Illuminate\Database\Eloquent\Model;

/** One generation of points, with everything that is needed to make the same points again. */
class SamplingPlanRun extends Model
{
    use PartOfSamplingPlan;

    protected $fillable = ['sampling_plan_id', 'status', 'progress', 'algorithm_version', 'input', 'input_hash', 'summary', 'points_count', 'message', 'started_by', 'finished_at'];

    protected function casts(): array
    {
        return ['input' => 'array', 'summary' => 'array', 'finished_at' => 'datetime', 'progress' => 'integer', 'points_count' => 'integer'];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
