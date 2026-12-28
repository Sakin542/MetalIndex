<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved position of the map with its layers and filters. It gives no access: what it shows is checked again. */
class MapView extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['project_id', 'user_id', 'name', 'state', 'is_shared'];

    protected $attributes = ['is_shared' => false];

    protected function casts(): array
    {
        return ['state' => 'array', 'is_shared' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Own ones, and those shared in a project this person sees. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $query->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('project_id'))->orWhere(fn (Builder $in) => $access->limitRecords($in)))
            ->where(fn (Builder $q) => $q->where($q->qualifyColumn('user_id'), $user->getKey())
                ->orWhere(fn (Builder $shared) => $shared->where('is_shared', true)->whereNotNull($shared->qualifyColumn('project_id'))));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
