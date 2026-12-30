<?php

namespace App\Policies;

use App\Enums\OrganizationPermission as Permission;
use App\Models\Organization;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Auth\Access\Response;

/** Actions on the organization itself. Who holds which permission: App\Enums\OrganizationRole. */
class OrganizationPolicy
{
    public function view(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::View);
    }

    /** The switcher shows the logos of all own organizations, so this route has no current one. */
    public function viewLogo(User $user, Organization $organization): Response
    {
        return $this->allowIf($user->hasPermission('organizations.view') || OrganizationAccess::for($user, $organization)->mayEnter());
    }

    public function update(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::Update);
    }

    public function archive(User $user, Organization $organization): Response
    {
        return $user->hasPermission('organizations.delete') ? Response::allow() : $this->check($user, $organization, Permission::Archive);
    }

    public function transfer(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::Transfer);
    }

    public function viewMembers(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::ViewMembers);
    }

    public function inviteMembers(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::InviteMembers);
    }

    public function manageDepartments(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::ManageDepartments);
    }

    public function createTeams(User $user, Organization $organization): Response
    {
        return OrganizationAccess::for($user, $organization)->checkCreateTeams();
    }

    public function manageSettings(User $user, Organization $organization): Response
    {
        return $this->check($user, $organization, Permission::ManageSettings);
    }

    /** The settings of field work also belong to the Project Managers of the organization. */
    public function viewFieldSettings(User $user, Organization $organization): Response
    {
        $access = OrganizationAccess::for($user, $organization);

        return $access->membership !== null && $user->hasPermission('field.manage') ? Response::allow() : $this->viewSettings($user, $organization);
    }

    public function manageFieldSettings(User $user, Organization $organization): Response
    {
        $access = OrganizationAccess::for($user, $organization);

        return $access->membership !== null && $user->hasPermission('field.manage') ? $access->allowUnlessReadOnly() : $access->check(Permission::ManageSettings);
    }

    public function leave(User $user, Organization $organization): Response
    {
        $access = OrganizationAccess::for($user, $organization);

        return $access->membership === null ? $this->allowIf(false) : $access->allowUnlessReadOnly();
    }

    // Reading for those who run the organization; also possible while it is read-only.

    /** Recent activity and the list of invitations. */
    public function supervise(User $user, Organization $organization): Response
    {
        return $this->allowIf(OrganizationAccess::for($user, $organization)->seesMemberDetails());
    }

    public function viewSettings(User $user, Organization $organization): Response
    {
        $access = OrganizationAccess::for($user, $organization);

        return $this->allowIf($access->support !== null || $access->role()?->has(Permission::ManageSettings) === true);
    }

    // Platform administration ---------------------------------------------------

    public function suspend(User $user, Organization $organization): bool
    {
        return $user->hasPermission('organizations.update');
    }

    /** Start a support visit. */
    public function visit(User $user, Organization $organization): bool
    {
        return $user->hasPermission('organizations.view');
    }

    public function assignOwner(User $user, Organization $organization): bool
    {
        return $user->hasPermission('organizations.update');
    }

    public function restore(User $user, Organization $organization): bool
    {
        return $user->hasPermission('organizations.delete');
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::deny('Your role in this organization does not allow this.');
    }

    private function check(User $user, Organization $organization, Permission $permission): Response
    {
        return OrganizationAccess::for($user, $organization)->check($permission);
    }
}
