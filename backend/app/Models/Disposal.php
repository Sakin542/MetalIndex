<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Asked for by one person, approved by another one, then done. */
class Disposal extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = ['project_id', 'sample_container_id', 'open_container_id', 'state', 'reason', 'requested_by', 'decided_by', 'decided_at', 'decision_note', 'method', 'disposed_by', 'disposed_at', 'note', 'request_key'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['decided_at' => UtcDateTime::class, 'disposed_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function disposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('sample_container_id'), SampleContainer::query()->withTrashed()->visibleTo($user)->select('sample_containers.id'));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_container_id' => SampleContainer::class];
    }
}
