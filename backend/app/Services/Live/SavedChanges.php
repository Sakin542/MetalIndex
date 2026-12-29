<?php

namespace App\Services\Live;

use ArrayObject;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Collects what one transaction changed and tells the open pages after its commit, once for
 * everything that was saved together. After a rollback nothing is sent. One object for the
 * whole request or job.
 */
abstract class SavedChanges
{
    /** Changes of the open transaction. An object, so that every callback of it finds the same list. */
    private ?ArrayObject $open = null;

    /** Committed, but waiting for the end of group(). @var list<array<string, mixed>>|null */
    private ?array $waiting = null;

    /** @param  list<array<string, mixed>>  $changes */
    abstract protected function send(array $changes): void;

    /** @param  array<string, mixed>  $change */
    protected function add(array $change): void
    {
        $changes = $this->open ??= new ArrayObject;
        $changes->append($change);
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

    /** The same, but the caller tells the open pages itself. */
    public function quietly(Closure $work): void
    {
        $this->waiting = [];
        try {
            $work();
        } finally {
            $this->waiting = null;
        }
    }
}
