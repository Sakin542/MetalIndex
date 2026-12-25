<?php

use App\Support\Tenancy\TenancyCheck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 08, stage 1 of 3: every tenant table gets organization_id, still nullable.
 * Stage 2 fills it, stage 3 checks it and makes it required.
 */
return new class extends Migration
{
    /** Always one organization's own. projects and laboratories have the column since STEP 05. */
    private const OWNED = [
        'project_user', 'instruments', 'sampling_sites', 'samples', 'sample_transfers', 'measurements', 'qaqc_records',
        'datasets', 'dataset_versions', 'analyses', 'analysis_versions', 'index_results', 'reports', 'research_notes',
        'citations', 'attachments', 'team_members',
    ];

    /** NULL means shared with everybody (catalogues) or personal (notifications). */
    private const MIXED = ['standards', 'standard_limits', 'pollution_indices', 'analytical_methods', 'notifications'];

    public function up(): void
    {
        // Before anything changes: codes become unique per organization, so stop on duplicates.
        TenancyCheck::stopOn(TenancyCheck::duplicateCodes(), 'Codes must be unique inside an organization. Rename these and run the migration again');

        foreach ([...self::OWNED, ...self::MIXED] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('organization_id')->nullable()->after('id'));
        }
    }

    public function down(): void
    {
        foreach ([...self::OWNED, ...self::MIXED] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('organization_id'));
        }
    }
};
