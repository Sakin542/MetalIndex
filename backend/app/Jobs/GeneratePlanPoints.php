<?php

namespace App\Jobs;

use App\Models\SamplingPlanRun;
use App\Services\Sampling\PlanGeneration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Points of a large plan. It runs in the organization that queued it (AppServiceProvider). */
class GeneratePlanPoints implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Less than retry_after (90), or a second worker would start it again. */
    public int $timeout = 80;

    public function __construct(private readonly int $runId) {}

    public function handle(PlanGeneration $generation): void
    {
        $generation->execute(SamplingPlanRun::query()->with('plan.project')->findOrFail($this->runId));
    }

    public function failed(?Throwable $e): void
    {
        $run = SamplingPlanRun::query()->find($this->runId);
        $run === null || app(PlanGeneration::class)->fail($run, $e);
    }
}
