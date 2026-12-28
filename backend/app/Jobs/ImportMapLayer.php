<?php

namespace App\Jobs;

use App\Models\MapLayerVersion;
use App\Services\Map\LayerUploads;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Reads a large uploaded map file. It runs in the organization that queued it (AppServiceProvider). */
class ImportMapLayer implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Less than retry_after (90), or a second worker would start it again. */
    public int $timeout = 80;

    public function __construct(private readonly int $versionId) {}

    public function handle(LayerUploads $uploads): void
    {
        $version = MapLayerVersion::query()->find($this->versionId);
        $version === null || $uploads->process($version);
    }

    /** A file that cannot be used has its message already; this is for a job that was stopped. */
    public function failed(?Throwable $e): void
    {
        $version = MapLayerVersion::query()->find($this->versionId);
        $version?->isOpen() && app(LayerUploads::class)->fail($version);
    }
}
