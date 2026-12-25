<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** One membership in one team (team_members). Through this class the row gets its organization. */
class TeamMember extends Pivot
{
    use BelongsToOrganization;

    protected $table = 'team_members';

    public $incrementing = true;

    protected function tenantParents(): array
    {
        return ['team_id' => Team::class, 'organization_member_id' => OrganizationMember::class];
    }
}
