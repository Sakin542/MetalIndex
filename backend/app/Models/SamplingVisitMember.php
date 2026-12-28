<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person in the team of a visit. */
class SamplingVisitMember extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['sampling_visit_id', 'user_id', 'is_leader'];

    protected function casts(): array
    {
        return ['is_leader' => 'boolean'];
    }

    /** @return BelongsTo<SamplingVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SamplingVisit::class, 'sampling_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function projectThrough(): array
    {
        return ['visit'];
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('visit', fn (Builder $visit) => $visit->visibleTo($user));
    }

    protected function tenantParents(): array
    {
        return ['sampling_visit_id' => SamplingVisit::class];
    }
}
