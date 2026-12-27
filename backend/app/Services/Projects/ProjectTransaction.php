<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Changes to one project happen one after the other: its row is locked first, then the
 * right to do it is checked again (RecordPolicy), with what is true by then.
 */
final class ProjectTransaction
{
    /**
     * @template T
     *
     * @param  Closure(Project): T  $change
     * @return T
     */
    public static function run(User $actor, Project $project, string $ability, Closure $change): mixed
    {
        return DB::transaction(function () use ($actor, $project, $ability, $change) {
            // Must stay the first query: MySQL fixes what a transaction sees at its first plain read.
            $locked = Project::query()->lockForUpdate()->findOrFail($project->getKey());
            Gate::forUser($actor)->authorize($ability, $locked);

            return $change($locked);
        });
    }
}
