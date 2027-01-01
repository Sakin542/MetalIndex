<?php

namespace App\Jobs;

use App\Models\CustodyExport;
use App\Services\Custody\CustodyFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A chain-of-custody record as PDF. */
class MakeCustodyForm implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $exportId) {}

    public function handle(CustodyFiles $files): void
    {
        $export = CustodyExport::query()->find($this->exportId);
        $export === null || $files->run($export);
    }

    public function failed(): void
    {
        $export = CustodyExport::query()->find($this->exportId);
        $export === null || app(CustodyFiles::class)->failed($export);
    }
}
