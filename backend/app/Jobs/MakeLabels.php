<?php

namespace App\Jobs;

use App\Models\LabelBatch;
use App\Services\Tracking\Labels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A PDF with many labels. */
class MakeLabels implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $batchId) {}

    public function handle(Labels $labels): void
    {
        $batch = LabelBatch::query()->find($this->batchId);
        $batch === null || $labels->run($batch);
    }

    public function failed(): void
    {
        $batch = LabelBatch::query()->find($this->batchId);
        $batch === null || app(Labels::class)->failed($batch);
    }
}
