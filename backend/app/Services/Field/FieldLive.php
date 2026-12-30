<?php

namespace App\Services\Field;

use App\Jobs\BroadcastFieldChanges;
use App\Models\Sample;
use App\Models\SamplingVisit;
use App\Services\Live\SavedChanges;
use App\Services\Tracking\TrackingLive;
use App\Support\Tenancy\TenantContext;

/**
 * Notices saved field work. After the commit the problems of the visit are worked out again
 * and the open pages are told: visit, site, sample, note, photo, signature, sync or record (its PDF). The ID is
 * that of the visit. What a phone sends together is checked once and is one message.
 */
class FieldLive extends SavedChanges
{
    /** What is only about a phone changes nothing in the visit. */
    private const NOT_CHECKED = ['sync', 'record'];

    public function note(SamplingVisit $visit, string $type): void
    {
        $this->ofVisitId($visit->id, (int) $visit->projectId(), $type);
    }

    public function ofSample(Sample $sample): void
    {
        $this->ofVisitId($sample->sampling_visit_id, $sample->project_id);
    }

    public function ofVisitId(?int $visitId, int $projectId, string $type = 'sample'): void
    {
        $visitId === null || $this->add(['organization' => TenantContext::current()->requireId(self::class), 'project' => $projectId, 'visit' => $visitId, 'type' => $type, 'version' => TrackingLive::now()]);
    }

    protected function send(array $changes): void
    {
        foreach (collect($changes)->groupBy('project') as $project => $rows) {
            // A failure here must not turn saved work into an error for the person who did it.
            rescue(fn () => TenantContext::current()->run($rows->first()['organization'], function () use ($project, $rows) {
                $changed = $rows->whereNotIn('type', self::NOT_CHECKED)->pluck('visit')->unique()->all();
                SamplingVisit::query()->whereKey($changed)->get()->each(app(FieldChecks::class)->save(...));
                $types = $rows->pluck('type')->unique();
                BroadcastFieldChanges::dispatch($project, $types->count() === 1 ? $types->first() : 'bulk', $rows->pluck('visit')->unique()->values()->all(), $rows->max('version'));
            }));
        }
    }
}
