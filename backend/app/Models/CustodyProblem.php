<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CustodyProblemKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something in the custody history that needs an explanation. Explaining it never removes it. */
class CustodyProblem extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = ['project_id', 'sample_id', 'sample_container_id', 'sample_transfer_id', 'kind', 'detail', 'found_key', 'state', 'explained_by', 'explained_at', 'explanation'];

    protected $attributes = ['version' => 1, 'state' => 'open'];

    protected function casts(): array
    {
        return ['kind' => CustodyProblemKind::class, 'explained_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class, 'sample_id');
    }

    /** @return BelongsTo<SampleTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(SampleTransfer::class, 'sample_transfer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function explainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'explained_by');
    }

    /** Of the samples and transfers this person sees. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $any) => $any->whereIn($query->qualifyColumn('sample_id'), Sample::query()->withTrashed()->visibleTo($user)->select('samples.id'))
            ->orWhere(fn (Builder $q) => $q->whereNull($query->qualifyColumn('sample_id'))->whereIn($query->qualifyColumn('sample_transfer_id'), SampleTransfer::query()->visibleTo($user)->select('sample_transfers.id'))));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_id' => Sample::class, 'sample_container_id' => SampleContainer::class, 'sample_transfer_id' => SampleTransfer::class];
    }
}
