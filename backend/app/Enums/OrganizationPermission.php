<?php

namespace App\Enums;

/** What an organization role can allow. Not connected to the platform permissions. */
enum OrganizationPermission: string
{
    case View = 'organization.view';
    case Update = 'organization.update';
    case Archive = 'organization.archive';
    case Transfer = 'organization.transfer';
    case ViewMembers = 'members.view';
    case InviteMembers = 'members.invite';
    case UpdateMembers = 'members.update';
    case RemoveMembers = 'members.remove';
    case ManageDepartments = 'departments.manage';
    case ManageTeams = 'teams.manage';
    case ManageSettings = 'settings.manage';

    public function label(): string
    {
        return match ($this) {
            self::View => 'View the organization',
            self::Update => 'Edit the organization',
            self::Archive => 'Archive the organization',
            self::Transfer => 'Transfer ownership',
            self::ViewMembers => 'View members',
            self::InviteMembers => 'Invite members',
            self::UpdateMembers => 'Change members',
            self::RemoveMembers => 'Remove members',
            self::ManageDepartments => 'Manage departments',
            self::ManageTeams => 'Manage teams',
            self::ManageSettings => 'Change settings',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::View => 'See the profile, departments and research teams',
            self::Update => 'Change name, logo and contact details, and see recent activity',
            self::Archive => 'Close the organization. Needs the password',
            self::Transfer => 'Hand the organization to another member. Needs the password',
            self::ViewMembers => 'See the names and roles of members',
            self::InviteMembers => 'Send, resend and cancel invitations',
            self::UpdateMembers => 'Change role or department, suspend and reactivate',
            self::RemoveMembers => 'End a membership',
            self::ManageDepartments => 'Create, edit, archive and restore departments',
            self::ManageTeams => 'Create, edit, archive and restore any team',
            self::ManageSettings => 'Change regional, research and membership settings',
        };
    }

    /** Still possible while the organization is suspended or archived. */
    public function isReadOnly(): bool
    {
        return in_array($this, [self::View, self::ViewMembers], true);
    }
}
