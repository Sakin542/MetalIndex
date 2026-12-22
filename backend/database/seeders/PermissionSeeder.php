<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Permission catalogue and the initial permissions of each system role.
 *
 * Idempotent: permissions are matched on slug and system-role permissions are
 * synced to the mapping below, so re-running restores the documented defaults.
 * Enforcement (middleware/policies) arrives with the RBAC step.
 */
class PermissionSeeder extends Seeder
{
    /** module => [slug => description] */
    public const PERMISSIONS = [
        'users' => [
            'users.view' => 'View user accounts',
            'users.create' => 'Create user accounts',
            'users.update' => 'Update user accounts',
            'users.delete' => 'Deactivate or delete user accounts',
            'roles.manage' => 'Assign roles and permissions',
        ],
        'organizations' => [
            'organizations.view' => 'View organizations',
            'organizations.create' => 'Create organizations',
            'organizations.update' => 'Update organizations',
            'organizations.delete' => 'Archive organizations',
        ],
        'projects' => [
            'projects.view' => 'View projects',
            'projects.create' => 'Create projects',
            'projects.update' => 'Update projects',
            'projects.delete' => 'Archive projects',
            'projects.manage_members' => 'Add and remove project members',
        ],
        'sampling' => [
            'sampling_sites.view' => 'View sampling sites',
            'sampling_sites.create' => 'Create sampling sites',
            'sampling_sites.update' => 'Update sampling sites',
            'sampling_sites.delete' => 'Archive sampling sites',
            'samples.view' => 'View samples',
            'samples.create' => 'Register samples',
            'samples.update' => 'Update samples',
            'samples.delete' => 'Archive samples',
            'samples.review' => 'Review and accept samples',
            'samples.transfer' => 'Record chain-of-custody transfers',
        ],
        'laboratory' => [
            'laboratories.view' => 'View laboratories, instruments and methods',
            'laboratories.manage' => 'Manage laboratories, instruments and analytical methods',
        ],
        'measurements' => [
            'measurements.view' => 'View measurements',
            'measurements.create' => 'Record measurements',
            'measurements.update' => 'Correct measurements before approval',
            'measurements.approve' => 'Validate and approve measurements',
        ],
        'pollution_indices' => [
            'indices.view' => 'View pollution index results',
            'indices.calculate' => 'Run pollution index calculations',
            'indices.manage' => 'Manage pollution index definitions',
            'standards.view' => 'View standards and limits',
            'standards.manage' => 'Manage standards, limits and the metal catalogue',
        ],
        'qaqc' => [
            'qaqc.view' => 'View QA/QC records',
            'qaqc.create' => 'Record QA/QC checks',
            'qaqc.review' => 'Review QA/QC checks',
        ],
        'gis' => [
            'gis.view' => 'View maps and spatial layers',
            'gis.export' => 'Export spatial data',
        ],
        'reports' => [
            'reports.view' => 'View reports',
            'reports.create' => 'Generate reports',
            'reports.approve' => 'Approve reports',
            'reports.export' => 'Export and download reports',
        ],
        'datasets' => [
            'datasets.view' => 'View datasets',
            'datasets.upload' => 'Upload and import datasets',
            'datasets.manage' => 'Manage datasets and their versions',
        ],
        'research' => [
            'analyses.view' => 'View analyses',
            'analyses.run' => 'Run analyses',
            'analyses.approve' => 'Approve analysis results',
            'research_notes.view' => 'View research notes',
            'research_notes.create' => 'Write research notes',
            'citations.manage' => 'Manage citations',
        ],
        'settings' => [
            'settings.view' => 'View platform settings',
            'settings.manage' => 'Change platform settings',
            'audit.view' => 'View the audit trail',
        ],
    ];

    private const VIEW = [
        'projects.view', 'sampling_sites.view', 'samples.view', 'laboratories.view', 'measurements.view',
        'indices.view', 'standards.view', 'qaqc.view', 'gis.view', 'reports.view', 'datasets.view',
        'analyses.view', 'research_notes.view',
    ];

    /**
     * Initial permissions per system role. '*' = every permission.
     *
     * @return array<string, list<string>>
     */
    public static function rolePermissions(): array
    {
        $all = collect(self::PERMISSIONS)->flatMap(fn ($perms) => array_keys($perms))->all();

        return [
            UserRole::SuperAdmin->value => $all,
            UserRole::Admin->value => array_values(array_diff($all, ['settings.manage'])),
            UserRole::ProjectManager->value => [...self::VIEW,
                'users.view', 'projects.create', 'projects.update', 'projects.manage_members',
                'samples.review', 'reports.create', 'reports.approve', 'reports.export',
                'research_notes.create', 'citations.manage', 'gis.export'],
            UserRole::Researcher->value => [...self::VIEW,
                'projects.create', 'projects.update', 'sampling_sites.create', 'sampling_sites.update',
                'samples.create', 'samples.update', 'samples.transfer', 'indices.calculate', 'gis.export',
                'reports.create', 'reports.export', 'datasets.upload', 'analyses.run',
                'research_notes.create', 'citations.manage'],
            UserRole::LabAnalyst->value => [...self::VIEW,
                'samples.transfer', 'measurements.create', 'measurements.update',
                'qaqc.create', 'datasets.upload', 'research_notes.create'],
            UserRole::Reviewer->value => [...self::VIEW,
                'samples.review', 'measurements.approve', 'qaqc.review', 'reports.approve',
                'analyses.approve', 'research_notes.create'],
            UserRole::Viewer->value => self::VIEW,
        ];
    }

    public function run(): void
    {
        $this->call(RoleSeeder::class);

        foreach (self::PERMISSIONS as $module => $permissions) {
            foreach ($permissions as $slug => $description) {
                Permission::updateOrCreate(
                    ['slug' => $slug],
                    ['name' => Str::headline(str_replace('.', ' ', $slug)), 'module' => $module, 'description' => $description],
                );
            }
        }

        $ids = Permission::pluck('id', 'slug');

        foreach (self::rolePermissions() as $roleSlug => $slugs) {
            Role::where('slug', $roleSlug)->firstOrFail()
                ->permissions()
                ->sync($ids->only(array_unique($slugs))->values()->all());
        }
    }
}
