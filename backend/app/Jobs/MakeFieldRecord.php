<?php

namespace App\Jobs;

use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Field\FieldRecordPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The field record of a visit as PDF. */
class MakeFieldRecord implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $visitId, public readonly int $userId) {}

    public function handle(FieldRecordPdf $pdf): void
    {
        $visit = SamplingVisit::query()->find($this->visitId);
        $visit === null || $pdf->run($visit, User::query()->findOrFail($this->userId));
    }

    public function failed(): void
    {
        $visit = SamplingVisit::query()->find($this->visitId);
        $visit === null || app(FieldRecordPdf::class)->failed($visit);
    }
}
