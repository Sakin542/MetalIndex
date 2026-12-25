<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\UserStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Membership of a user in an organization, with the role there. Kept after the
 * person leaves (status left or removed), so past work stays connected.
 */
class OrganizationMember extends Model
{
    use BelongsToOrganization, HasFactory;

    /** Written by the organization services only, never from request input. */
    protected $guarded = [];

    protected $attributes = ['department_id' => null, 'status' => 'active', 'ended_at' => null];

    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members')->using(TeamMember::class)->withPivot('role')->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), MembershipStatus::Active);
    }

    /**
     * Active Owners who can really sign in.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActiveOwners(Builder $query): void
    {
        $query->active()
            ->where($this->qualifyColumn('role'), OrganizationRole::Owner)
            ->whereIn($this->qualifyColumn('user_id'), User::query()->select('id')->where('status', UserStatus::Active));
    }

    protected function tenantParents(): array
    {
        return ['department_id' => Department::class];
    }
}
