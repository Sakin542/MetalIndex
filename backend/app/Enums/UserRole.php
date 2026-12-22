<?php

namespace App\Enums;

/**
 * Slugs of the system roles stored in the `roles` table (users get them
 * through `role_user`). Permissions per role are seeded by PermissionSeeder;
 * enforcement middleware arrives with the RBAC step.
 *
 * Public registration always assigns Researcher. Every other role, the
 * administrator roles especially, is granted by an administrator.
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
        return self::Researcher;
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
            self::SuperAdmin => 'Full control of the platform, including administrators and system settings.',
            self::Admin => 'Manages users, organizations, reference data and platform configuration.',
            self::Researcher => 'Runs projects, sampling, analyses and reports.',
            self::LabAnalyst => 'Records laboratory measurements, instruments, methods and QA/QC.',
            self::ProjectManager => 'Coordinates projects, teams and approvals.',
            self::Reviewer => 'Reviews and approves results and reports.',
            self::Viewer => 'Read-only access to authorized projects.',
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

    public function isAdministrator(): bool
    {
        return $this === self::SuperAdmin || $this === self::Admin;
    }
}
