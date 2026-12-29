<?php

namespace App\Jobs;

use App\Models\SampleImport;
use App\Services\Samples\SampleFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A long CSV file with samples. Rows are recognised, so doing it again after a crash makes no second samples. */
class ImportSamples implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $importId) {}

    public function handle(SampleFiles $files): void
    {
        $import = SampleImport::query()->find($this->importId);
        $import === null || $files->run($import);
    }

    public function failed(): void
    {
        $import = SampleImport::query()->find($this->importId);
        $import === null || app(SampleFiles::class)->close($import, 'failed');
    }
}
