<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invitation to join MetalIndex with a given role or, with an organization, to
 * become a member of that organization. Only a hash of the link's
 * token is stored. Open = not accepted, not cancelled and not expired.
 */
class UserInvitation extends Model
{
    /** Written by InvitationService only, never from request input. */
    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /** Same defaults as the database, so a new model is complete before a reload. */
    protected $attributes = ['organization_id' => null, 'organization_role' => null, 'department_id' => null, 'open_scope' => 0, 'accepted_at' => null, 'accepted_user_id' => null, 'cancelled_at' => null];

    protected function casts(): array
    {
        return [
            'organization_role' => OrganizationRole::class,
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Invitations to the platform itself (STEP 06). @param  Builder<self>  $query */
    public function scopeToPlatform(Builder $query): void
    {
        $query->whereNull('organization_id');
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** pending, accepted, cancelled or expired. */
    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->cancelled_at !== null => 'cancelled',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    /** @param  Builder<self>  $query */
    public function scopeWithStatus(Builder $query, string $status): void
    {
        match ($status) {
            'accepted' => $query->whereNotNull('accepted_at'),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'expired' => $query->whereNull(['accepted_at', 'cancelled_at'])->where('expires_at', '<=', now()),
            default => $query->whereNull(['accepted_at', 'cancelled_at'])->where('expires_at', '>', now()),
        };
    }

    /**
     * {invitation} outside an organization means an invitation to the platform; those
     * of an organization are only reachable below it (scoped binding).
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return $this->resolveRouteBindingQuery(self::query()->toPlatform(), $value, $field)->first();
    }

    public function isForAdmin(): bool
    {
        return $this->role->slug === UserRole::Admin->value;
    }
}
