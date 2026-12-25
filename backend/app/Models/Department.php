<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Enums\MembershipStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Department of an organization. Archived, never deleted. */
class Department extends Model
{
    use BelongsToOrganization, HasFactory;

    /** `organization_id`, `head_user_id` and `status` are set by DepartmentService only. */
    protected $fillable = ['name', 'code', 'description'];

    protected $attributes = ['description' => null, 'head_user_id' => null, 'status' => 'active'];

    protected function casts(): array
    {
        return ['status' => ActiveStatus::class];
    }

    /** @return BelongsTo<User, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    /** People whose main department this is. @return HasMany<OrganizationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function currentMembers(): HasMany
    {
        return $this->members()->whereIn('status', MembershipStatus::current());
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<Team, $this> */
    public function activeTeams(): HasMany
    {
        return $this->teams()->where('status', ActiveStatus::Active);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }
}
