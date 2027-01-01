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
            'organizations.view' => ['View all organizations', 'See the list of all organizations and open one for a support visit', null],
            'organizations.create' => ['Create organizations', 'Add organizations', null],
            'organizations.update' => ['Supervise organizations', 'Suspend and restore organizations and assign an Owner', null],
            'organizations.delete' => ['Archive organizations', 'Archive and restore any organization', null],
        ],
        'projects' => [
            'projects.view' => ['View projects', 'See the projects one belongs to', null],
            'projects.view_all' => ['View all projects', 'See every project of the organizations one belongs to', null],
            'projects.create' => ['Create projects', 'Start projects', null],
            'projects.update' => ['Edit projects', 'Set objectives, study area and timeline', null],
            'projects.delete' => ['Archive projects', 'Archive projects', null],
            'projects.manage_members' => ['Manage project members', 'Add and remove project members', null],
            'projects.view_progress' => ['Track progress', 'Follow sampling, laboratory and QA/QC progress', null],
            'projects.export' => ['Export project data', 'Download the project list as CSV', null],
        ],
        'sampling' => [
            'sampling_sites.view' => ['View sampling sites', 'See sampling sites', null],
            'sampling_sites.create' => ['Register sampling sites', 'Register and import sites with coordinates, depths, photos and notes', null],
            'sampling_sites.update' => ['Edit sampling sites', 'Change sites and add photos and notes', null],
            'sampling_sites.delete' => ['Archive and delete sampling sites', 'Archive and restore sites, delete sites without samples, and remove notes', null],
            'sampling_plans.view' => ['View sampling plans', 'See sampling plans and the schedule', null],
            'sampling_plans.create' => ['Draft sampling plans', 'Create and edit drafts, generate and review their points', null],
            'sampling_plans.manage' => ['Manage sampling plans', 'Approve and archive sampling plans, create sites from them and plan visits', null],
            'samples.view' => ['View samples', 'See samples', null],
            'samples.create' => ['Register samples', 'Register collected samples', null],
            'samples.update' => ['Edit samples', 'Change samples', null],
            'samples.delete' => ['Archive samples', 'Archive samples', null],
            'samples.print_labels' => ['Print sample labels', 'Print QR and barcode labels and link pre-printed ones. Laboratory Analysts only print again', null],
            'samples.track' => ['Track samples', 'Record custody events and use check lists', null],
            'samples.manage_codes' => ['Manage tracking codes', 'Replace codes, make pre-printed labels and export the history of samples', null],
            'samples.transfer' => ['Send transfers', 'Make and send transfers of the containers they hold', null],
            'custody.manage' => ['Manage custody', 'Cancel transfers, explain problems, approve disposals and export chain-of-custody records', null],
            'storage.manage' => ['Manage storage', 'Set up storage places, their people and temperature ranges', null],
            'samples.review' => ['Receive samples', 'Accept or reject received samples with a reason', null],
            'field.collect' => ['Collect data in the field', 'Prepare assigned visits for a phone, collect, sync and sign them', null],
            'field.manage' => ['Manage field work', 'Reopen visits, approve proposed sites, decide about held records and make field records as PDF', null],
            'field_data.import' => ['Import field data', 'Import samples from CSV', null],
        ],
        'laboratory' => [
            'laboratories.view' => ['View laboratories', 'See the profile, instruments, methods, accreditation and capabilities of laboratories', null],
            'laboratories.manage' => ['Manage laboratories', 'Work in the laboratories one belongs to. What exactly depends on the role there, see LABORATORY.md', null],
        ],
        'measurements' => [
            'measurements.view' => ['View measurements', 'See laboratory results', null],
            'measurements.create' => ['Enter results', 'Enter results one by one or in batches', null],
            'measurements.import' => ['Import results', 'Import results from CSV', null],
            'measurements.update' => ['Edit results', 'Change results before sign-off', null],
            'measurements.flag' => ['Flag results', 'Flag suspicious results and request a re-test', null],
            'measurements.sign_off' => ['Sign off results', 'Sign off laboratory results', null],
            'measurements.correct' => ['Correct signed-off results', 'Record a correction with a reason', null],
            'anomalies.review' => ['Review anomalies', 'See results far from the others of the same metal', null],
            'measurements.approve' => ['Approve results', 'Approve results for use in research', null],
        ],
        'qaqc' => [
            'qaqc.view' => ['View QA/QC', 'See QA/QC records', null],
            'qaqc.create' => ['Record QA/QC', 'Record blanks, duplicates, reference materials and recovery', null],
            'qaqc.review' => ['Review QA/QC', 'Review QA/QC checks', null],
        ],
        'reference_data' => [
            'standards.view' => ['View standards', 'See environmental standards and limits', null],
            'metals.propose' => ['Propose metals', 'Write drafts of metals for the own organization', null],
            'metals.create' => ['Add metals', 'Add metals and saved groups to the own organization, and accept drafts', null],
            'metals.manage' => ['Manage standard metals', 'Change the standard metals that everybody shares. Administrators only', null],
            'units.manage' => ['Manage units', 'Change the default units of the standard metals. Administrators only', null],
            'standards.manage' => ['Manage standards', 'Manage standards and their limits', 27],
            'thresholds.manage' => ['Manage thresholds', 'Manage thresholds', 31],
        ],
        'pollution_indices' => [
            'indices.manage' => ['Manage index formulas', 'Manage pollution index definitions', 30],
            'indices.view' => ['View pollution indices', 'See pollution index results', null],
            'indices.calculate' => ['Calculate pollution indices', 'Run pollution index calculations', null],
        ],
        'gis' => [
            'gis.view' => ['View maps', 'See maps and heatmaps', null],
            'gis.analyze' => ['Run spatial analysis', 'Use spatial analysis', null],
            'gis.export' => ['Export spatial data', 'Export spatial data', null],
            'gis.layers.upload' => ['Upload map layers', 'Upload layers to a project and edit the own ones', null],
            'gis.layers.manage' => ['Manage map layers', 'Edit and archive every layer of a project, and share map views', null],
            'gis.system_layers.manage' => ['Manage system map layers', 'Edit, publish and archive the layers of the whole platform', null],
        ],
        'research' => [
            'analyses.view' => ['View analyses', 'See statistics and trends', null],
            'analyses.run' => ['Run analyses', 'Run statistics and trends', null],
            'analyses.compare' => ['Compare data', 'Search, filter and compare data', null],
            'analyses.approve' => ['Approve analyses', 'Approve analysis results', 76],
            'research_notes.view' => ['View research notes', 'See research notes', null],
            'research_notes.create' => ['Write research notes', 'Write research notes', null],
            'citations.manage' => ['Manage citations', 'Manage citations', null],
        ],
        'workflow' => [
            'alerts.view' => ['Receive alerts', 'Get alerts for exceedances and QA/QC failures', null],
            'notifications.update_preferences' => ['Set notification preferences', 'Choose which notifications to receive', null],
            'tasks.assign' => ['Assign tasks', 'Assign tasks and deadlines', null],
            'submissions.create' => ['Submit data for review', 'Submit reports for review and answer comments', null],
            'submissions.review' => ['Review submitted data', 'See the results and reports that wait for a review', null],
            'unapproved_data.view' => ['View unapproved data', 'See drafts and data that is not approved yet', null],
        ],
        'reports' => [
            'datasets.view' => ['View datasets', 'See datasets', null],
            'datasets.upload' => ['Upload datasets', 'Upload datasets', null],
            'datasets.manage' => ['Manage datasets', 'Manage datasets and their versions', null],
            'datasets.download' => ['Download datasets', 'Download permitted datasets', null],
            'reports.view' => ['View reports', 'See reports', null],
            'reports.create' => ['Create reports', 'Generate reports', null],
            'reports.approve' => ['Approve reports', 'Approve, reject or return reports', null],
            'reports.export' => ['Export reports', 'Download reports as CSV or print them as PDF', null],
        ],
        'ai' => [
            'ai.models.manage' => ['Manage AI models', 'Manage AI models and cost limits', 57],
            'ai.predictions.run' => ['Run predictions', 'Predict later values from the trend of approved results', null],
            'ai.ocr.use' => ['Use lab report OCR', 'Extract values from laboratory reports', 62],
            'ai.documents.search' => ['Search research papers', 'Search the public catalogue OpenAlex', null],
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
     * other permission, and the others show or change people and organizations of the
     * whole platform. Work inside one organization is decided by the organization role.
     */
    public const ADMIN_ONLY = [
        'users.view', 'users.invite', 'users.update', 'users.assign_role', 'users.activate', 'users.suspend',
        'users.deactivate', 'users.force_logout', 'users.send_password_reset', 'users.export',
        'roles.update', 'role_requests.review', 'activity_logs.view', 'activity_logs.export', 'login_history.view',
        'organizations.view', 'organizations.create', 'organizations.update', 'organizations.delete',
        'gis.system_layers.manage', 'metals.manage', 'units.manage',
    ];

    /** Read access to approved research data, shared by every role. */
    private const READ = [
        'projects.view', 'sampling_sites.view', 'sampling_plans.view', 'samples.view', 'measurements.view', 'standards.view',
        'laboratories.view', 'indices.view', 'gis.view', 'analyses.view', 'analyses.compare', 'datasets.view', 'datasets.download',
        'reports.view', 'reports.export', 'ai.summaries.view', 'notifications.update_preferences',
    ];

    /** Extra read access of everyone who works on research data. */
    private const READ_WORKING = ['unapproved_data.view', 'qaqc.view', 'research_notes.view'];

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
                'projects.view_progress', 'projects.export', 'sampling_sites.create', 'sampling_sites.update', 'sampling_sites.delete', 'sampling_plans.create', 'sampling_plans.manage', 'samples.create', 'samples.update', 'samples.delete', 'samples.print_labels', 'samples.track', 'samples.manage_codes', 'samples.transfer', 'custody.manage', 'storage.manage', 'field.collect', 'field.manage', 'field_data.import', 'metals.propose', 'metals.create', 'gis.analyze', 'gis.export', 'gis.layers.upload', 'gis.layers.manage', 'alerts.view', 'tasks.assign',
                'submissions.review', 'measurements.approve', 'analyses.approve', 'reports.create', 'reports.approve',
                'ai.assistant.use', 'ai.agents.approve'],
            UserRole::Researcher => [...self::READ, ...self::READ_WORKING, 'role_requests.create',
                'sampling_sites.create', 'sampling_sites.update', 'sampling_plans.create', 'gis.analyze', 'gis.export', 'gis.layers.upload',
                'samples.create', 'samples.update', 'samples.print_labels', 'samples.track', 'samples.transfer', 'field.collect', 'field_data.import', 'metals.propose',
                'datasets.upload', 'indices.calculate', 'analyses.run', 'submissions.create',
                'research_notes.create', 'citations.manage', 'reports.create',
                'ai.predictions.run', 'ai.documents.search', 'ai.assistant.use', 'ai.agents.run'],
            UserRole::LabAnalyst => [...self::READ, ...self::READ_WORKING, 'role_requests.create',
                'samples.review', 'samples.print_labels', 'samples.track', 'samples.transfer', 'storage.manage', 'laboratories.manage', 'metals.propose',
                'measurements.create', 'measurements.import', 'measurements.update', 'measurements.flag',
                'measurements.sign_off', 'measurements.correct', 'anomalies.review',
                'qaqc.create', 'qaqc.review', 'reports.create', 'ai.ocr.use'],
            UserRole::Viewer => [...self::READ, 'role_requests.create'],
            // Retired roles.
            UserRole::SuperAdmin, UserRole::Reviewer => [],
        };
    }
}
