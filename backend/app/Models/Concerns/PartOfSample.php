<?php

namespace App\Models\Concerns;

use App\Models\Sample;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Belongs to one sample and follows its access. */
trait PartOfSample
{
    use BelongsToOrganization, BelongsToProject;

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** Not only the project: an analyst does not see every sample of it. @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('sample_id'), Sample::query()->visibleTo($user)->select('samples.id'));
    }

    protected static function projectThrough(): array
    {
        return ['sample'];
    }

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class];
    }
}
