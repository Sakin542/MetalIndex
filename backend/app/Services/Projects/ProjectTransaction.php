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
    /** Who answers for what somebody else wrote down, see onBehalf(). */
    private static ?User $manager = null;

    /**
     * A Project Manager accepts what a person collected before they lost access. The records
     * keep the name of that person; whether they may be saved is asked for the manager.
     */
    public static function onBehalf(User $manager, Closure $work): mixed
    {
        self::$manager = $manager;
        try {
            return $work();
        } finally {
            self::$manager = null;
        }
    }

    /** Whose rights count for what this person does. */
    public static function answering(User $actor): User
    {
        return self::$manager ?? $actor;
    }

    public static function isOnBehalf(): bool
    {
        return self::$manager !== null;
    }

    /**
     * The same lock for custody. Who may do it is asked by CustodyAccess, because laboratories
     * work with containers of projects they are not in, and because it goes on after a project is closed.
     *
     * @template T
     *
     * @param  Closure(Project): T  $change
     * @return T
     */
    public static function locked(int $projectId, Closure $change): mixed
    {
        return DB::transaction(fn () => $change(Project::query()->withTrashed()->lockForUpdate()->findOrFail($projectId)));
    }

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
            Gate::forUser(self::$manager ?? $actor)->authorize($ability, $record ?? $locked);

            return $change($locked, $record);
        });
    }
}
