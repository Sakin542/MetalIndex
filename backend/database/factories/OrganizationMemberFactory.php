<?php

namespace Database\Factories;

use App\Enums\OrganizationRole;
use App\Models\OrganizationMember;
use App\Models\User;

/** @extends TenantFactory<OrganizationMember> */
class OrganizationMemberFactory extends TenantFactory
{
    protected $model = OrganizationMember::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'role' => OrganizationRole::Member,
            'joined_at' => now(),
        ];
    }
}
