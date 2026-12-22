<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Role of a member within one project (project_user.member_role). Platform-wide roles live in the roles table.
 */
enum ProjectMemberRole: string
{
    use HasLabels;

    case Manager = 'manager';
    case Researcher = 'researcher';
    case Analyst = 'analyst';
    case Reviewer = 'reviewer';
    case Viewer = 'viewer';
}
