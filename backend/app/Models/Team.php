<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Enums\TeamRole;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Research team of an organization, with exactly one leader. Archived, never deleted. */
class Team extends Model
{
    use BelongsToOrganization, HasFactory;

    /** `organization_id`, `department_id` and `status` are set by TeamService only. */
    protected $fillable = ['name', 'description', 'research_focus'];

    protected $attributes = ['department_id' => null, 'description' => null, 'research_focus' => null, 'status' => 'active'];

    protected function casts(): array
    {
        return ['status' => ActiveStatus::class];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsToMany<OrganizationMember, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'team_members')->using(TeamMember::class)->withPivot('role')->withTimestamps();
    }

    /** A collection with one entry. @return BelongsToMany<OrganizationMember, $this> */
    public function leaders(): BelongsToMany
    {
        return $this->members()->wherePivot('role', TeamRole::Leader->value);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }

    protected function tenantParents(): array
    {
        return ['department_id' => Department::class];
    }
}
