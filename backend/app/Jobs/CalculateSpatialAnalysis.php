<?php

namespace App\Jobs;

use App\Services\Spatial\SpatialRuns;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Calculates one analysis with the newest data. It runs in the organization that queued it (AppServiceProvider). */
class CalculateSpatialAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Less than retry_after (90), or a second worker would start it again. The worker process stops itself before. */
    public int $timeout = 85;

    /** @param  int|null  $userId  Who asked for it; NULL: a change of the data */
    public function __construct(private readonly int $analysisId, private readonly ?int $userId = null) {}

    public function handle(SpatialRuns $runs): void
    {
        $runs->execute($this->analysisId, $this->userId);
    }

    public function failed(?Throwable $e): void
    {
        app(SpatialRuns::class)->lost($this->analysisId, $e);
    }
}
