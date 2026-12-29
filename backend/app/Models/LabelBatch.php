<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One PDF with labels: who made it, when, with which codes, and how far it is. */
class LabelBatch extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['project_id', 'kind', 'reprint_of_id', 'settings', 'status', 'total', 'request_key', 'created_by'];

    protected $attributes = ['status' => 'queued', 'processed' => 0];

    protected function casts(): array
    {
        return ['settings' => 'array', 'total' => 'integer', 'processed' => 'integer'];
    }

    /** In the order of the labels. @return BelongsToMany<TrackingCode, $this> */
    public function codes(): BelongsToMany
    {
        return $this->belongsToMany(TrackingCode::class, 'label_batch_codes')->orderBy('label_batch_codes.id');
    }

    /** A file with the label of a sample the person does not see is not for them. @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->limitRecords($query);
        $access->seesAll() || $query->whereDoesntHave('codes', fn (Builder $q) => $q->whereNotNull('sample_container_id')->whereNotIn('sample_container_id', SampleContainer::query()->withTrashed()->visibleTo($user)->select('sample_containers.id')));
    }

    /** @return HasMany<self, $this> */
    public function reprints(): HasMany
    {
        return $this->hasMany(self::class, 'reprint_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'reprint_of_id' => self::class];
    }
}
