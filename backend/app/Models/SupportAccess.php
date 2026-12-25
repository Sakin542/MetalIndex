<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One visit of a platform administrator to an organization: read-only, with a reason
 * and an end. Kept forever, so the organization can see who looked and why.
 */
class SupportAccess extends Model
{
    use BelongsToOrganization;

    /** Written by SupportAccessService only, never from request input. */
    protected $guarded = [];

    protected $attributes = ['ended_at' => null];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'expires_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @param  Builder<self>  $query */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('ended_at'))->where($this->qualifyColumn('expires_at'), '>', now());
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
