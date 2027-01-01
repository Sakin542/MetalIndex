<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * The code on the label of one container, or of one instrument. It never moves to another one and is never
 * deleted: a lost label makes it "replaced", and scanning it still leads to the container.
 */
class TrackingCode extends Model
{
    use BelongsToOrganization, BelongsToProject, ProtectsScientificHistory;

    public const UNUSED = 'unused';

    public const ACTIVE = 'active';

    public const REPLACED = 'replaced';

    protected $fillable = ['project_id', 'code', 'sample_container_id', 'active_container_id', 'instrument_id', 'active_instrument_id', 'status', 'label_batch_id', 'created_by', 'linked_by', 'linked_at'];

    protected $attributes = ['prints' => 0];

    protected function casts(): array
    {
        return ['linked_at' => UtcDateTime::class, 'replaced_at' => UtcDateTime::class, 'prints' => 'integer'];
    }

    /** Also a removed one: its label still exists. @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    /** The label PDFs it is in. @return BelongsToMany<LabelBatch, $this> */
    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(LabelBatch::class, 'label_batch_codes')->orderBy('label_batches.id');
    }

    /** Not only the project: the code of a container that an analyst does not see is not shown either. @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->limitRecords($query);
        $query->whereNull($query->qualifyColumn('instrument_id'));
        $access->seesAll() || $query->where(fn (Builder $any) => $any->whereNull($any->qualifyColumn('sample_container_id'))->orWhereIn($any->qualifyColumn('sample_container_id'), SampleContainer::query()->withTrashed()->visibleTo($user)->select('sample_containers.id')));
    }

    /** @return BelongsTo<User, $this> */
    public function replacer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replaced_by');
    }

    protected function mutableColumns(): array
    {
        return match ($this->getRawOriginal('status')) {
            self::UNUSED => ['status', 'sample_container_id', 'active_container_id', 'linked_by', 'linked_at', 'prints'],
            self::ACTIVE => ['status', 'active_container_id', 'active_instrument_id', 'replaced_by', 'replaced_at', 'replace_reason', 'prints'],
            default => ['prints'],
        };
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_container_id' => SampleContainer::class, 'active_container_id' => SampleContainer::class, 'label_batch_id' => LabelBatch::class, 'instrument_id' => Instrument::class];
    }
}
