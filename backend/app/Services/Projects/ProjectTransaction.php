<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Changes to one project happen one after the other: its row is locked first, then the
 * right to do it is checked again (RecordPolicy), with what is true by then. With $record
 * that right is asked for a record of the project, e.g. a sampling site, and the closure
 * gets it freshly read.
 */
final class ProjectTransaction
{
    /**
     * @template T
     *
     * @param  Closure(Project, ?Model): T  $change
     * @return T
     */
    public static function run(User $actor, Project $project, string $ability, Closure $change, ?Model $record = null): mixed
    {
        return DB::transaction(function () use ($actor, $project, $ability, $change, $record) {
            // Must stay the first query: MySQL fixes what a transaction sees at its first plain read.
            $locked = Project::query()->lockForUpdate()->findOrFail($project->getKey());
            $record = $record?->exists ? $record->newQuery()->findOrFail($record->getKey()) : $record;
            Gate::forUser($actor)->authorize($ability, $record ?? $locked);

            return $change($locked, $record);
        });
    }
}
