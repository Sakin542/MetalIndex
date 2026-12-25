<?php

namespace App\Policies;

use App\Enums\OrganizationPermission as Permission;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Auth\Access\Response;

/** Nobody acts on their own membership here, and only an Owner acts on an Owner. */
class OrganizationMemberPolicy
{
    public function update(User $user, OrganizationMember $member): Response
    {
        return $this->check($user, $member, Permission::UpdateMembers);
    }

    public function remove(User $user, OrganizationMember $member): Response
    {
        return $this->check($user, $member, Permission::RemoveMembers);
    }

    private function check(User $user, OrganizationMember $member, Permission $permission): Response
    {
        return OrganizationAccess::for($user, $member->loadMissing('organization')->organization)->checkMember($permission, $member);
    }
}
