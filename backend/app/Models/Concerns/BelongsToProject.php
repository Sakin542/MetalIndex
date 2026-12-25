<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * For records that follow the access of a project. Lists use visibleTo($user); a record
 * in a route ({sample}) is looked up the same way, so a hidden project answers 404.
 */
trait BelongsToProject
{
    /**
     * Relations that lead to the project when the table has no project_id. The first one
     * that is filled counts.
     *
     * @return list<string>
     */
    protected static function projectThrough(): array
    {
        return [];
    }

    /** @return list<string> */
    public function projectPath(): array
    {
        return static::projectThrough();
    }

    /** Whether every member of the organization sees records that have no project. */
    protected static function visibleWithoutProject(): bool
    {
        return false;
    }

    public function projectId(): ?int
    {
        foreach (static::projectThrough() as $relation) {
            $record = $this->loadMissing($relation)->getRelation($relation);

            if ($record !== null) {
                return $record->projectId();
            }
        }

        return static::projectThrough() === [] ? ($this->getAttributes()['project_id'] ?? null) : null;
    }

    /** Records this person can see now. @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        ProjectAccess::for($user)->limitRecords($query, static::projectThrough(), static::visibleWithoutProject());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = Auth::user();
        $query = parent::resolveRouteBindingQuery($query, $value, $field);

        return $user instanceof User ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }
}
