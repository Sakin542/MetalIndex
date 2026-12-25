<?php

namespace App\Enums;

/**
 * Slugs of the system roles stored in the `roles` table (users get them
 * through `role_user`, one per user). What a role may do is decided by its
 * permissions (App\Support\Access\PermissionCatalogue), not by its name.
 *
 * Public registration always assigns Viewer. Every other role is granted by an
 * administrator. SuperAdmin and Reviewer were retired in STEP 06; the cases
 * remain because older migrations and the roles table still refer to them.
 */
enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Researcher = 'researcher';
    case LabAnalyst = 'lab_analyst';
    case ProjectManager = 'project_manager';
    case Reviewer = 'reviewer';
    case Viewer = 'viewer';

    /** Role given to every self-registered account. */
    public static function default(): self
    {
        return self::Viewer;
    }

    /**
     * The five platform roles, most powerful first.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::ProjectManager, self::Researcher, self::LabAnalyst, self::Viewer];
    }

    /** @return list<string> */
    public static function assignableValues(): array
    {
        return array_column(self::assignable(), 'value');
    }

    /**
     * Roles a user with this role may ask for: higher ones, never Admin.
     *
     * @return list<self>
     */
    public function requestable(): array
    {
        return array_values(array_filter(
            self::assignable(),
            fn (self $role) => $role !== self::Admin && $role->rank() < $this->rank(),
        ));
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Administrator',
            self::Admin => 'Administrator',
            self::Researcher => 'Researcher',
            self::LabAnalyst => 'Laboratory Analyst',
            self::ProjectManager => 'Project Manager',
            self::Reviewer => 'Reviewer',
            self::Viewer => 'Viewer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Retired in STEP 06, replaced by Administrator.',
            self::Admin => 'Controls access: users, roles, permissions, monitoring and platform configuration.',
            self::Researcher => 'Records sampling, runs analyses and writes reports in assigned projects.',
            self::LabAnalyst => 'Receives samples, enters laboratory results and QA/QC, and signs them off.',
            self::ProjectManager => 'Plans projects, manages their teams and approves data and reports.',
            self::Reviewer => 'Retired in STEP 06.',
            self::Viewer => 'Reads approved projects, results, maps and reports.',
        };
    }

    /** Most powerful first; used to pick a user's primary role for display. */
    public function rank(): int
    {
        return match ($this) {
            self::SuperAdmin => 0,
            self::Admin => 1,
            self::ProjectManager => 2,
            self::Researcher => 3,
            self::LabAnalyst => 4,
            self::Reviewer => 5,
            self::Viewer => 6,
        };
    }
}
