<?php

use App\Support\Tenancy\TenancyCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 08, stage 3 of 3: check, then require. From here on the database itself refuses a
 * record whose parent belongs to another organization: every link to a parent is also a
 * foreign key on (organization_id, parent). Deleting is restricted, never cascaded.
 */
return new class extends Migration
{
    /** Parents need a unique (organization_id, id) as the target of those keys. */
    private const PARENTS = [
        'projects', 'laboratories', 'instruments', 'sampling_sites', 'samples', 'measurements', 'datasets', 'analyses',
        'research_notes', 'departments', 'teams', 'organization_members',
    ];

    /** table => [foreign key => parent] */
    private const CHILDREN = [
        'project_user' => ['project_id' => 'projects'],
        'instruments' => ['laboratory_id' => 'laboratories'],
        'sampling_sites' => ['project_id' => 'projects'],
        'samples' => ['project_id' => 'projects'],
        'sample_transfers' => ['sample_id' => 'samples'],
        'measurements' => ['sample_id' => 'samples', 'laboratory_id' => 'laboratories', 'instrument_id' => 'instruments'],
        'qaqc_records' => ['sample_id' => 'samples', 'measurement_id' => 'measurements', 'laboratory_id' => 'laboratories'],
        'datasets' => ['project_id' => 'projects'],
        'dataset_versions' => ['dataset_id' => 'datasets'],
        'analyses' => ['project_id' => 'projects', 'dataset_id' => 'datasets'],
        'analysis_versions' => ['analysis_id' => 'analyses'],
        'index_results' => ['analysis_id' => 'analyses', 'sampling_site_id' => 'sampling_sites', 'sample_id' => 'samples'],
        'reports' => ['project_id' => 'projects', 'analysis_id' => 'analyses'],
        'research_notes' => ['project_id' => 'projects'],
        'citations' => ['project_id' => 'projects', 'research_note_id' => 'research_notes'],
        'attachments' => ['project_id' => 'projects'],
        'team_members' => ['team_id' => 'teams', 'organization_member_id' => 'organization_members'],
        // Had organization_id before this step.
        'organization_members' => ['department_id' => 'departments'],
        'teams' => ['department_id' => 'departments'],
        'user_invitations' => ['department_id' => 'departments'],
        'activity_logs' => ['project_id' => 'projects'],
    ];

    private const NULLABLE_BEFORE = ['organization_members', 'teams', 'user_invitations', 'activity_logs'];

    /** table => code column, unique per organization (projects, laboratories and departments are already) */
    private const CODES = [
        'sampling_sites' => 'site_code', 'samples' => 'sample_code', 'reports' => 'report_code',
        'datasets' => 'dataset_code', 'analyses' => 'analysis_code', 'instruments' => 'instrument_code',
    ];

    private const MIXED = ['standards', 'standard_limits', 'pollution_indices', 'analytical_methods', 'notifications'];

    /** Shared and own records may have the same name; NULL would not count in a unique key. */
    private const MIXED_UNIQUE = [
        'standards' => [['issuing_authority', 'name', 'version'], ['organization_scope', 'issuing_authority', 'name', 'version']],
        'pollution_indices' => [['code', 'version'], ['organization_scope', 'code', 'version']],
        'analytical_methods' => [['method_code', 'version'], ['organization_scope', 'method_code', 'version']],
    ];

    public function up(): void
    {
        TenancyCheck::stopOn([
            ...TenancyCheck::missing(),
            ...TenancyCheck::mismatches(),
        ], 'These records must be corrected before organization_id can be required');

        foreach (self::PARENTS as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unique(['organization_id', 'id'], "{$table}_org_id_unique"));
        }

        foreach (self::CHILDREN as $table => $links) {
            Schema::table($table, function (Blueprint $t) use ($table, $links) {
                if (! in_array($table, self::NULLABLE_BEFORE, true)) {
                    $t->unsignedBigInteger('organization_id')->nullable(false)->change();
                    $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
                }
                foreach ($links as $key => $parent) {
                    // The index also serves "everything of this parent in this organization".
                    $t->index(['organization_id', $key], "{$table}_org_{$key}_index");
                    $t->foreign(['organization_id', $key], "{$table}_org_{$key}_foreign")
                        ->references(['organization_id', 'id'])->on($parent)->restrictOnDelete();
                }
                if (isset(self::CODES[$table])) {
                    $t->unique(['organization_id', self::CODES[$table]], "{$table}_org_code_unique");
                }
            });
        }

        foreach (self::MIXED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
                $t->index('organization_id');
            });
        }
        foreach (self::MIXED_UNIQUE as $table => [$old, $new]) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('organization_scope')->virtualAs('coalesce(organization_id, 0)'));
            Schema::table($table, fn (Blueprint $t) => $t->unique($new, "{$table}_scope_unique"));
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique($old));
        }

        // Newest entries of one organization.
        Schema::table('activity_logs', fn (Blueprint $t) => $t->index(['organization_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropIndex(['organization_id', 'created_at']));

        foreach (self::MIXED_UNIQUE as $table => [$old]) {
            Schema::table($table, fn (Blueprint $t) => $t->unique($old));
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique("{$table}_scope_unique"));
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('organization_scope'));
        }
        foreach (self::MIXED as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign(['organization_id']));
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex(['organization_id']));
        }
        // MySQL dropped the index of these older keys because the new one covers it.
        foreach (['user_invitations', 'activity_logs'] as $table) {
            if (! Schema::hasIndex($table, ['organization_id'])) {
                Schema::table($table, fn (Blueprint $t) => $t->index('organization_id'));
            }
        }
        // All keys first: a parent's unique index cannot go while a child points at it.
        foreach (self::CHILDREN as $table => $links) {
            Schema::table($table, function (Blueprint $t) use ($table, $links) {
                foreach (array_keys($links) as $key) {
                    $t->dropForeign(DB::getDriverName() === 'sqlite' ? ['organization_id', $key] : "{$table}_org_{$key}_foreign");
                }
                if (! in_array($table, self::NULLABLE_BEFORE, true)) {
                    $t->dropForeign(['organization_id']);
                }
            });
        }
        foreach (self::CHILDREN as $table => $links) {
            Schema::table($table, function (Blueprint $t) use ($table, $links) {
                if (isset(self::CODES[$table])) {
                    $t->dropUnique("{$table}_org_code_unique");
                }
                foreach (array_keys($links) as $key) {
                    $t->dropIndex("{$table}_org_{$key}_index");
                }
                if (! in_array($table, self::NULLABLE_BEFORE, true)) {
                    $t->unsignedBigInteger('organization_id')->nullable()->change();
                }
            });
        }
        foreach (self::PARENTS as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique("{$table}_org_id_unique"));
        }
    }
};
