<?php

namespace App\Services\Samples;

use App\Jobs\BroadcastSampleChanges;
use App\Models\Sample;
use App\Services\Live\SavedChanges;
use App\Support\Tenancy\TenantContext;

/** Notices saved samples and tells open pages. */
class SampleLive extends SavedChanges
{
    /** @param  string  $type  created, updated, status or deleted */
    public function note(Sample $sample, string $type): void
    {
        $this->add(['organization' => $sample->organization_id, 'project' => $sample->project_id, 'id' => $sample->id, 'type' => $type, 'version' => $sample->version]);
    }

    /** Something about many samples changed that is not in their own rows, e.g. the end of their holding time. */
    public function many(int $projectId): void
    {
        rescue(fn () => BroadcastSampleChanges::dispatch($projectId, null, 'bulk', null));
    }

    protected function send(array $changes): void
    {
        foreach (collect($changes)->groupBy('project') as $project => $rows) {
            $first = $rows->last();
            $types = $rows->pluck('type');
            $type = collect(['deleted', 'created', 'status'])->first(fn (string $t) => $types->contains($t), 'updated');
            // A failure here must not turn a saved change into an error for the person who made it.
            rescue(fn () => TenantContext::current()->run($first['organization'], fn () => $rows->unique('id')->count() > 1
                ? $this->many($project)
                : BroadcastSampleChanges::dispatch($project, $first['id'], $type, $first['version'])));
        }
    }
}
