<?php

namespace App\Support\Access;

use App\Enums\UserRole;

/**
 * Every permission of the platform and the default permissions of each role.
 *
 * Code always checks these names, never role names (the Admin protection rules
 * are the only exception). A permission with a step number belongs to a feature
 * of that later step: it exists now so an administrator can plan access, but
 * nothing uses it yet.
 */
final class PermissionCatalogue
{
    /** group => [slug => [name, description, step (null = available now)]] */
    private const GROUPS = [
        'users' => [
            'users.view' => ['View users', 'See the user list, user details and user counts', null],
            'users.invite' => ['Invite users', 'Send, resend and cancel invitations', null],
            'users.update' => ['Edit users', 'Edit the profile of other users', null],
            'users.assign_role' => ['Assign roles', 'Change the platform role of a user', null],
            'users.activate' => ['Activate users', 'Activate pending, suspended or deactivated accounts', null],
            'users.suspend' => ['Suspend users', 'Block an account, optionally until a date', null],
            'users.deactivate' => ['Deactivate users', 'Block an account until it is activated again', null],
            'users.force_logout' => ['Force logout', 'End all sessions of a user', null],
            'users.send_password_reset' => ['Send password reset link', 'Email a password reset link to a user', null],
            'users.export' => ['Export users', 'Download the user list as CSV', null],
        ],
        'access' => [
            'roles.view' => ['View roles and permissions', 'See the permission matrix', null],
            'roles.update' => ['Edit role permissions', 'Change what each role may do. Administrators only', null],
            'role_requests.create' => ['Request a higher role', 'Ask an administrator for a higher role', null],
            'role_requests.review' => ['Review role requests', 'Approve or reject role requests', null],
        ],
        'monitoring' => [
            'activity_logs.view' => ['View activity log', 'See who changed what and when', null],
            'activity_logs.export' => ['Export activity log', 'Download the activity log as CSV', null],
            'login_history.view' => ['View login history', 'See sign-ins and failed logins of all users', null],
        ],
        'organizations' => [
            'organizations.view' => ['View all organizations', 'See every organization on the platform and choose its first Owner', null],
            'organizations.create' => ['Create organizations', 'Add organizations', null],
            'organizations.update' => ['Edit organizations', 'Change or suspend any organization', null],
            'organizations.delete' => ['Archive organizations', 'Archive and restore any organization', null],
        ],
        'projects' => [
            'projects.view' => ['View projects', 'See the projects one belongs to', 9],
            'projects.view_all' => ['View all projects', 'See every project on the platform', 9],
            'projects.create' => ['Create projects', 'Start projects', 9],
            'projects.update' => ['Edit projects', 'Set objectives, study area and timeline', 9],
            'projects.delete' => ['Archive projects', 'Archive projects', 9],
            'projects.manage_members' => ['Manage project members', 'Add and remove project members', 9],
            'projects.view_progress' => ['Track progress', 'Follow sampling, laboratory and QA/QC progress', 51],
            'projects.export' => ['Export project data', 'Export the data of a project', 90],
        ],
        'sampling' => [
            'sampling_sites.view' => ['View sampling sites', 'See sampling sites', 10],
            'sampling_sites.create' => ['Create sampling sites', 'Add sites with GPS, photos and notes', 10],
            'sampling_sites.update' => ['Edit sampling sites', 'Change sampling sites', 10],
            'sampling_sites.delete' => ['Archive sampling sites', 'Archive sampling sites', 10],
            'sampling_plans.manage' => ['Plan sampling', 'Plan sampling and schedules', 11],
            'samples.view' => ['View samples', 'See samples', 14],
            'samples.create' => ['Register samples', 'Register collected samples', 14],
            'samples.update' => ['Edit samples', 'Change samples', 14],
            'samples.delete' => ['Archive samples', 'Archive samples', 14],
            'samples.print_labels' => ['Print sample labels', 'Print QR labels', 15],
            'samples.transfer' => ['Record transfers', 'Record chain-of-custody transfers', 17],
            'samples.review' => ['Receive samples', 'Accept or reject received samples with a reason', 17],
            'field_data.import' => ['Import field data', 'Import field data from CSV or Excel', 23],
        ],
        'laboratory' => [
            'laboratories.view' => ['View laboratories', 'See laboratories, instruments and methods', 20],
            'laboratories.manage' => ['Manage laboratories', 'Manage instruments, calibration, maintenance and methods', 20],
        ],
        'measurements' => [
            'measurements.view' => ['View measurements', 'See laboratory results', 22],
            'measurements.create' => ['Enter results', 'Enter results one by one or in batches', 22],
            'measurements.import' => ['Import results', 'Import results from CSV or Excel', 23],
            'measurements.update' => ['Edit results', 'Change results before sign-off', 25],
            'measurements.flag' => ['Flag results', 'Flag suspicious results and request a re-test', 26],
            'measurements.sign_off' => ['Sign off results', 'Sign off laboratory results', 26],
            'measurements.correct' => ['Correct signed-off results', 'Record a correction with a reason', 26],
            'anomalies.review' => ['Review anomalies', 'Review detected anomalies', 43],
            'measurements.approve' => ['Approve results', 'Approve results for use in research', 76],
        ],
        'qaqc' => [
            'qaqc.view' => ['View QA/QC', 'See QA/QC records', 26],
            'qaqc.create' => ['Record QA/QC', 'Record blanks, duplicates, reference materials and recovery', 26],
            'qaqc.review' => ['Review QA/QC', 'Review QA/QC checks', 26],
        ],
        'reference_data' => [
            'standards.view' => ['View standards', 'See environmental standards and limits', null],
            'metals.manage' => ['Manage metals', 'Change the metal catalogue. Works through the API; its page arrives in step 18', null],
            'units.manage' => ['Manage units', 'Manage concentration units', 18],
            'standards.manage' => ['Manage standards', 'Manage standards and their limits', 27],
            'thresholds.manage' => ['Manage thresholds', 'Manage thresholds', 31],
        ],
        'pollution_indices' => [
            'indices.manage' => ['Manage index formulas', 'Manage pollution index definitions', 30],
            'indices.view' => ['View pollution indices', 'See pollution index results', 30],
            'indices.calculate' => ['Calculate pollution indices', 'Run pollution index calculations', 30],
        ],
        'gis' => [
            'gis.view' => ['View maps', 'See maps and heatmaps', 12],
            'gis.analyze' => ['Run spatial analysis', 'Use spatial analysis', 49],
            'gis.export' => ['Export spatial data', 'Export spatial data', 49],
        ],
        'research' => [
            'analyses.view' => ['View analyses', 'See statistics and trends', 36],
            'analyses.run' => ['Run analyses', 'Run statistics and trends', 36],
            'analyses.compare' => ['Compare data', 'Search, filter and compare data', 54],
            'analyses.approve' => ['Approve analyses', 'Approve analysis results', 76],
            'research_notes.view' => ['View research notes', 'See research notes', 77],
            'research_notes.create' => ['Write research notes', 'Write research notes', 77],
            'citations.manage' => ['Manage citations', 'Manage citations', 78],
        ],
        'workflow' => [
            'alerts.view' => ['Receive alerts', 'Get alerts for exceedances and QA/QC failures', 73],
            'notifications.update_preferences' => ['Set notification preferences', 'Choose which notifications to receive', 74],
            'tasks.assign' => ['Assign tasks', 'Assign tasks and deadlines', 75],
            'submissions.create' => ['Submit data for review', 'Save drafts, submit data and respond to comments', 76],
            'submissions.review' => ['Review submitted data', 'Approve, reject or return data with comments', 76],
            'unapproved_data.view' => ['View unapproved data', 'See drafts and data that is not approved yet', 76],
        ],
        'reports' => [
            'datasets.view' => ['View datasets', 'See datasets', 87],
            'datasets.upload' => ['Upload datasets', 'Upload datasets', 23],
            'datasets.manage' => ['Manage datasets', 'Manage datasets and their versions', 87],
            'datasets.download' => ['Download datasets', 'Download permitted datasets', 87],
            'reports.view' => ['View reports', 'See reports', 88],
            'reports.create' => ['Create reports', 'Generate reports', 88],
            'reports.approve' => ['Approve reports', 'Approve, reject or return reports', 88],
            'reports.export' => ['Export reports', 'Download reports, charts and tables', 90],
        ],
        'ai' => [
            'ai.models.manage' => ['Manage AI models', 'Manage AI models and cost limits', 57],
            'ai.predictions.run' => ['Run predictions', 'Run ML/DL predictions', 59],
            'ai.ocr.use' => ['Use lab report OCR', 'Extract values from laboratory reports', 62],
            'ai.documents.search' => ['Search research papers', 'Search research papers with RAG', 65],
            'ai.agents.approve' => ['Approve AI agent actions', 'Approve actions proposed by AI agents', 67],
            'ai.assistant.use' => ['Use the AI assistant', 'Chat with the AI assistant', 69],
            'ai.summaries.view' => ['Read AI summaries', 'Read AI summaries of approved data', 69],
            'ai.agents.run' => ['Run AI agents', 'Start AI agents. They act with the permissions of the user who started them', 70],
            'ai.usage.view' => ['View AI usage', 'See AI usage and cost', 71],
            'ai.audit.view' => ['View AI audit log', 'See what AI tools did', 72],
        ],
        'settings' => [
            'backups.manage' => ['Manage backups', 'Create and restore backups', 94],
            'settings.view' => ['View system settings', 'See system settings', 100],
            'settings.manage' => ['Change system settings', 'Change system settings', 100],
        ],
    ];

    public const GROUP_LABELS = [
        'users' => 'User management',
        'access' => 'Roles and access',
        'monitoring' => 'Monitoring',
        'organizations' => 'Organizations',
        'projects' => 'Projects',
        'sampling' => 'Sampling',
        'laboratory' => 'Laboratory',
        'measurements' => 'Measurements',
        'qaqc' => 'QA/QC',
        'reference_data' => 'Reference data',
        'pollution_indices' => 'Pollution indices',
        'gis' => 'Maps and GIS',
        'research' => 'Research',
        'workflow' => 'Collaboration and review',
        'reports' => 'Reports and datasets',
        'ai' => 'Artificial intelligence',
        'settings' => 'System',
    ];

    /** The Admin role can never lose these: someone must always be able to manage users and roles. */
    public const ADMIN_LOCKED = [
        'users.view', 'users.invite', 'users.update', 'users.assign_role', 'users.activate', 'users.suspend',
        'users.deactivate', 'users.force_logout', 'users.send_password_reset',
        'roles.view', 'roles.update', 'role_requests.review', 'activity_logs.view',
    ];

    /**
     * Only for the Admin role: whoever holds roles.update could give themselves every
     * other permission, and organizations.* reaches into every organization. Work
     * inside one organization is decided by the organization role instead.
     */
    public const ADMIN_ONLY = ['roles.update', 'organizations.view', 'organizations.create', 'organizations.update', 'organizations.delete'];

    /** Read access to approved research data, shared by every role. */
    private const READ = [
        'projects.view', 'sampling_sites.view', 'samples.view', 'measurements.view', 'standards.view',
        'indices.view', 'gis.view', 'analyses.view', 'analyses.compare', 'datasets.view', 'datasets.download',
        'reports.view', 'reports.export', 'ai.summaries.view', 'notifications.update_preferences',
    ];

    /** Extra read access of everyone who works on research data. */
    private const READ_WORKING = ['unapproved_data.view', 'qaqc.view', 'laboratories.view', 'research_notes.view'];

    /** @return list<array{slug: string, name: string, module: string, description: string, is_available: bool, available_in_step: int|null}> */
    public static function all(): array
    {
        $rows = [];

        foreach (self::GROUPS as $module => $permissions) {
            foreach ($permissions as $slug => [$name, $description, $step]) {
                $rows[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'module' => $module,
                    'description' => $description,
                    'is_available' => $step === null,
                    'available_in_step' => $step,
                ];
            }
        }

        return $rows;
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_column(self::all(), 'slug');
    }

    /** @return list<string> Default permissions of a platform role. */
    public static function defaultsFor(UserRole $role): array
    {
        return match ($role) {
            UserRole::Admin => self::slugs(),
            UserRole::ProjectManager => [...self::READ, ...self::READ_WORKING,
                'projects.create', 'projects.update', 'projects.delete', 'projects.manage_members',
                'projects.view_progress', 'projects.export', 'sampling_plans.manage', 'alerts.view', 'tasks.assign',
                'submissions.review', 'measurements.approve', 'analyses.approve', 'reports.create', 'reports.approve',
                'ai.assistant.use', 'ai.agents.approve'],
            UserRole::Researcher => [...self::READ, ...self::READ_WORKING, 'role_requests.create',
                'sampling_sites.create', 'sampling_sites.update', 'gis.analyze', 'gis.export',
                'samples.create', 'samples.update', 'samples.print_labels', 'samples.transfer', 'field_data.import',
                'datasets.upload', 'indices.calculate', 'analyses.run', 'submissions.create',
                'research_notes.create', 'citations.manage', 'reports.create',
                'ai.predictions.run', 'ai.documents.search', 'ai.assistant.use', 'ai.agents.run'],
            UserRole::LabAnalyst => [...self::READ, ...self::READ_WORKING, 'role_requests.create',
                'samples.review', 'laboratories.manage',
                'measurements.create', 'measurements.import', 'measurements.update', 'measurements.flag',
                'measurements.sign_off', 'measurements.correct', 'anomalies.review',
                'qaqc.create', 'qaqc.review', 'reports.create', 'ai.ocr.use'],
            UserRole::Viewer => [...self::READ, 'role_requests.create'],
            // Retired roles.
            UserRole::SuperAdmin, UserRole::Reviewer => [],
        };
    }
}
