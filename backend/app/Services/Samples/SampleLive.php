<?php

namespace App\Services\Samples;

use App\Jobs\BroadcastSampleChanges;
use App\Models\Sample;
use App\Support\Tenancy\TenantContext;
use ArrayObject;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Notices saved samples and tells open pages, once for everything that was saved together.
 * After a rollback nothing is sent. One object for the whole request or job.
 */
class SampleLive
{
    /** Changes of the open transaction. An object, so that every callback of it finds the same list. */
    private ?ArrayObject $open = null;

    /** Committed, but waiting for the end of group(). @var list<array<string, mixed>>|null */
    private ?array $waiting = null;

    /** @param  string  $type  created, updated, status or deleted */
    public function note(Sample $sample, string $type): void
    {
        $changes = $this->open ??= new ArrayObject;
        $changes->append(['organization' => $sample->organization_id, 'project' => $sample->project_id, 'id' => $sample->id, 'type' => $type, 'version' => $sample->version]);
        // Every change has a callback: that of a savepoint which was rolled back is dropped by Laravel. The first one does the work.
        DB::afterCommit(function () use ($changes) {
            $this->open === $changes && $this->open = null;
            $all = $changes->exchangeArray([]);
            $this->waiting === null ? $this->send($all) : $this->waiting = [...$this->waiting, ...$all];
        });
    }

    /**
     * Several transactions that count as one change, e.g. an import or a bulk action.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function group(Closure $work): mixed
    {
        if ($this->waiting !== null) {
            return $work();
        }
        $this->waiting = [];
        try {
            return $work();
        } finally {
            [$all, $this->waiting] = [$this->waiting, null];
            $this->send($all);
        }
    }

    /** The same, but the caller tells the open pages, with many(). */
    public function quietly(Closure $work): void
    {
        $this->waiting = [];
        try {
            $work();
        } finally {
            $this->waiting = null;
        }
    }

    /** Something about many samples changed that is not in their own rows, e.g. the end of their holding time. */
    public function many(int $projectId): void
    {
        rescue(fn () => BroadcastSampleChanges::dispatch($projectId, null, 'bulk', null));
    }

    /** @param  list<array<string, mixed>>  $changes */
    private function send(array $changes): void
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
