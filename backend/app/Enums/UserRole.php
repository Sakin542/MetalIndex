<?php

namespace App\Enums;

/**
 * Platform roles. STEP 04 only stores the role; STEP 05 (RBAC) attaches
 * permissions to each one.
 *
 * Public registration always creates a Researcher. Every other role,
 * Admin especially, is granted by an administrator, never self-selected.
 */
enum UserRole: string
{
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
            self::Admin => 'Administrator',
            self::Researcher => 'Researcher',
            self::LabAnalyst => 'Laboratory Analyst',
            self::ProjectManager => 'Project Manager',
            self::Reviewer => 'Reviewer',
            self::Viewer => 'Viewer',
        };
    }
}
