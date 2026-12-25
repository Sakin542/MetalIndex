<?php

namespace App\Policies;

use App\Models\OrganizationMember;
use App\Models\Team;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Auth\Access\Response;

/**
 * Owners and Organization Admins manage every team, a Department Head those of the
 * own department, and a Team Leader the details and people of the own team.
 */
class TeamPolicy
{
    /** Edit details, add and remove people, hand over the leadership. */
    public function update(User $user, Team $team): Response
    {
        return $this->access($user, $team)->checkEditTeam($team);
    }

    /** Archive and restore. */
    public function archive(User $user, Team $team): Response
    {
        return $this->access($user, $team)->checkTeamsOf($team->department_id);
    }

    /** Like update; everyone may also take themselves out. */
    public function removeMember(User $user, Team $team, OrganizationMember $member): Response
    {
        return $member->user_id === $user->getKey()
            ? $this->access($user, $team)->allowUnlessReadOnly()
            : $this->update($user, $team);
    }

    private function access(User $user, Team $team): OrganizationAccess
    {
        return OrganizationAccess::for($user, $team->loadMissing('organization')->organization);
    }
}
