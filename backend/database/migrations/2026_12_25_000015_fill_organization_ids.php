<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * STEP 08, stage 2 of 3: the organization comes from the record a row belongs to.
 * Rows without any link go to the organization "Unassigned records"; nothing is guessed
 * and nothing is deleted. Running it again changes only rows that are still empty.
 */
return new class extends Migration
{
    public const UNASSIGNED = 'UNASSIGNED';

    /** In this order, so a parent is filled before its children: [table, foreign key, parent table]. */
    private const LINKS = [
        ['project_user', 'project_id', 'projects'],
        ['instruments', 'laboratory_id', 'laboratories'],
        ['sampling_sites', 'project_id', 'projects'],
        ['samples', 'project_id', 'projects'],
        ['sample_transfers', 'sample_id', 'samples'],
        ['measurements', 'sample_id', 'samples'],
        ['qaqc_records', 'sample_id', 'samples'],
        ['qaqc_records', 'measurement_id', 'measurements'],
        ['qaqc_records', 'laboratory_id', 'laboratories'],
        ['datasets', 'project_id', 'projects'],
        ['dataset_versions', 'dataset_id', 'datasets'],
        ['analyses', 'project_id', 'projects'],
        ['analysis_versions', 'analysis_id', 'analyses'],
        ['index_results', 'analysis_id', 'analyses'],
        ['reports', 'project_id', 'projects'],
        ['research_notes', 'project_id', 'projects'],
        ['citations', 'project_id', 'projects'],
        ['citations', 'research_note_id', 'research_notes'],
        ['attachments', 'project_id', 'projects'],
        ['team_members', 'team_id', 'teams'],
        ['activity_logs', 'project_id', 'projects'],
    ];

    /** attachments.attachable_type => table */
    private const ATTACHABLE = [
        'project' => 'projects', 'sampling_site' => 'sampling_sites', 'sample' => 'samples', 'measurement' => 'measurements',
        'laboratory' => 'laboratories', 'index_result' => 'index_results', 'qaqc_record' => 'qaqc_records', 'report' => 'reports',
        'dataset' => 'datasets', 'analysis' => 'analyses', 'research_note' => 'research_notes', 'department' => 'departments', 'team' => 'teams',
    ];

    public function up(): void
    {
        foreach (self::LINKS as [$table, $key, $parent]) {
            $this->fill(DB::table($table), $table, $key, $parent);
        }
        foreach (self::ATTACHABLE as $type => $parent) {
            $this->fill(DB::table('attachments')->where('attachable_type', $type), 'attachments', 'attachable_id', $parent);
        }

        $this->keepUnlinkedRows();
        $this->moveLogos();
    }

    private function fill(Builder $rows, string $table, string $key, string $parent): void
    {
        $rows->whereNull("{$table}.organization_id")->whereNotNull("{$table}.{$key}")->update([
            'organization_id' => DB::table($parent, 'parent_row')->select('parent_row.organization_id')->whereColumn('parent_row.id', "{$table}.{$key}"),
        ]);
    }

    private function keepUnlinkedRows(): void
    {
        $counts = array_filter(array_combine(
            $tables = array_values(array_diff(array_unique(array_column(self::LINKS, 0)), ['activity_logs'])),
            array_map(fn (string $table) => DB::table($table)->whereNull('organization_id')->count(), $tables),
        ));

        if ($counts === []) {
            return;
        }

        $id = DB::table('organizations')->where('code', self::UNASSIGNED)->value('id') ?? DB::table('organizations')->insertGetId([
            'name' => 'Unassigned records',
            'code' => self::UNASSIGNED,
            'slug' => 'unassigned-records',
            'organization_type' => 'other',
            'description' => 'Records from before STEP 08 without a link to any organization.',
            'country' => 'ZZ', // ISO 3166: unknown
            'status' => 'archived',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($counts as $table => $count) {
            DB::table($table)->whereNull('organization_id')->update(['organization_id' => $id]);
        }

        $summary = implode(', ', array_map(fn ($table, $count) => "{$table}: {$count}", array_keys($counts), $counts));
        DB::table('activity_logs')->insert([
            'organization_id' => $id,
            'action' => 'records_unassigned',
            'module' => 'organizations',
            'description' => "Records without a link to an organization were kept here (STEP 08 migration): {$summary}",
            'new_values' => json_encode($counts),
            'created_at' => now(),
        ]);

        if (! app()->runningUnitTests()) {
            fwrite(STDOUT, PHP_EOL."  Moved to the organization \"Unassigned records\": {$summary}".PHP_EOL);
        }
    }

    /** Every file of an organization lives below organizations/{id}/. */
    private function moveLogos(): void
    {
        $disk = Storage::disk('local');

        foreach (DB::table('organizations')->where('logo_path', 'like', 'organization-logos/%')->get(['id', 'logo_path']) as $organization) {
            $new = "organizations/{$organization->id}/logos/".Str::afterLast($organization->logo_path, '/');

            if ($disk->exists($organization->logo_path) && $disk->copy($organization->logo_path, $new)) {
                DB::table('organizations')->where('id', $organization->id)->update(['logo_path' => $new]);
                $disk->delete($organization->logo_path);
            }
        }
    }

    public function down(): void
    {
        // The columns are dropped by the previous migration. Moved logos keep working where they are.
    }
};
