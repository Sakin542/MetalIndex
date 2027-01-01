<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** STEP 08, STEP 09 and STEP 10 on a database that already holds research data. */
class ExistingDataMigrationTest extends TestCase
{
    use DatabaseMigrations;

    /** Migrations 2026_12_25_000014 to 2027_01_05_000002. */
    private const STEPS = 32;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:rollback', ['--step' => self::STEPS])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('samples', 'organization_id'));
    }

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId([...$values, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{organization: int, project: int, site: int, sample: int} */
    private function research(string $code, int $user): array
    {
        $organization = $this->insert('organizations', ['name' => $code, 'code' => $code, 'slug' => strtolower($code), 'organization_type' => 'university', 'country' => 'BD', 'status' => 'active']);
        $this->insert('organization_members', ['organization_id' => $organization, 'user_id' => $user, 'role' => 'member', 'status' => 'active', 'joined_at' => now()]);
        $project = $this->insert('projects', ['organization_id' => $organization, 'name' => "River {$code}", 'project_code' => "P-{$code}", 'description' => 'x', 'start_date' => '2026-01-01', 'status' => 'active', 'project_manager_id' => $user]);
        $site = $this->insert('sampling_sites', ['project_id' => $project, 'site_name' => 'Bridge', 'site_code' => "ST-{$code}", 'site_type' => 'river', 'sampling_environment' => 'water', 'latitude' => 23.7, 'longitude' => 90.4, 'country' => 'BD', 'site_status' => 'active', 'created_by' => $user]);
        $sample = $this->insert('samples', ['project_id' => $project, 'sampling_site_id' => $site, 'sample_code' => "S-{$code}", 'sample_type' => 'surface_water', 'collection_date' => '2026-02-01', 'status' => 'collected', 'collected_by' => $user]);
        $this->insert('project_user', ['project_id' => $project, 'user_id' => $user, 'member_role' => 'manager']);

        return compact('organization', 'project', 'site', 'sample');
    }

    private function user(): int
    {
        return $this->insert('users', ['name' => 'Old User', 'email' => 'old@example.test', 'password' => 'x', 'status' => 'active']);
    }

    public function test_old_records_get_the_organization_of_their_project_and_nothing_is_lost(): void
    {
        $user = $this->user();
        $a = $this->research('AAA', $user);
        $b = $this->research('BBB', $user);
        $before = DB::table('samples')->orderBy('id')->pluck('sample_code', 'id')->all();

        $this->artisan('migrate')->assertSuccessful();

        foreach ([$a, $b] as $set) {
            $this->assertSame($set['organization'], (int) DB::table('samples')->where('id', $set['sample'])->value('organization_id'));
            $this->assertSame($set['organization'], (int) DB::table('sampling_sites')->where('id', $set['site'])->value('organization_id'));
            $this->assertSame($set['organization'], (int) DB::table('project_user')->where('project_id', $set['project'])->value('organization_id'));
        }
        $this->assertSame($before, DB::table('samples')->orderBy('id')->pluck('sample_code', 'id')->all());
        $this->assertFalse(DB::table('organizations')->where('code', 'UNASSIGNED')->exists());
        $this->artisan('metalindex:check-tenancy')->assertSuccessful();
    }

    public function test_records_without_a_link_are_kept_in_an_archived_organization_and_reported(): void
    {
        $user = $this->user();
        $note = $this->insert('attachments', ['user_id' => $user, 'file_name' => 'a.pdf', 'original_name' => 'a.pdf', 'file_path' => 'old/a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 5, 'file_category' => 'document']);

        $this->artisan('migrate')->assertSuccessful();

        $kept = DB::table('organizations')->where('code', 'UNASSIGNED')->first();
        $this->assertSame('archived', $kept->status);
        $this->assertSame((int) $kept->id, (int) DB::table('attachments')->where('id', $note)->value('organization_id'));
        $this->assertStringContainsString('attachments: 1', DB::table('activity_logs')->where('action', 'records_unassigned')->value('description'));
    }

    public function test_duplicate_codes_stop_the_migration_before_anything_changes(): void
    {
        $user = $this->user();
        $a = $this->research('AAA', $user);
        $second = $this->insert('projects', ['organization_id' => $a['organization'], 'name' => 'Lake', 'project_code' => 'P-2', 'description' => 'x', 'start_date' => '2026-01-01', 'status' => 'active', 'project_manager_id' => $user]);
        $this->insert('sampling_sites', ['project_id' => $second, 'site_name' => 'Same code', 'site_code' => 'ST-AAA', 'site_type' => 'lake', 'sampling_environment' => 'water', 'latitude' => 23.7, 'longitude' => 90.4, 'country' => 'BD', 'site_status' => 'active', 'created_by' => $user]);

        try {
            $this->artisan('migrate');
            $this->fail('The migration must stop.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ST-AAA is used 2 times', $e->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('samples', 'organization_id'));

        DB::table('sampling_sites')->where('project_id', $second)->update(['site_code' => 'ST-2']);
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame(2, DB::table('sampling_sites')->where('organization_id', $a['organization'])->count());
    }

    public function test_old_projects_keep_their_text_status_and_code_and_the_step_can_be_undone(): void
    {
        $user = $this->user();
        $id = $this->research('AAA', $user)['project'];
        $project = fn (int $id) => (array) DB::table('projects')->where('id', $id)->first();
        $long = "Measure lead\nCompare with the WHO guideline";
        DB::table('projects')->where('id', $id)->update(['objectives' => $long]);
        $more = fn (string $code, array $values) => $this->insert('projects', ['organization_id' => $project($id)['organization_id'], 'name' => $code, 'project_code' => $code, 'description' => 'x', 'start_date' => '2026-01-01', 'project_manager_id' => $user, ...$values]);
        $planning = $more('P-2', ['status' => 'planning', 'objectives' => 'One line']);
        $deleted = $more('P-3', ['status' => 'active', 'deleted_at' => now()]);
        $completed = $more('P-4', ['status' => 'completed', 'deleted_at' => now()]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(['active', 'P-AAA', 1], [$project($id)['status'], $project($id)['project_code'], (int) $project($id)['version']]);
        $this->assertSame([['Measure lead', $long]], DB::table('project_objectives')->where('project_id', $id)->get()->map(fn ($o) => [$o->title, $o->description])->all());
        $this->assertSame(['One line', null], [DB::table('project_objectives')->where('project_id', $planning)->value('title'), DB::table('project_objectives')->where('project_id', $planning)->value('description')]);
        $this->assertSame('draft', $project($planning)['status']);
        foreach ([$deleted => 'on_hold', $completed => 'completed'] as $archived => $before) {
            $this->assertSame(['archived', $before, null], [$project($archived)['status'], $project($archived)['status_before_archive'], $project($archived)['deleted_at']]);
        }

        $this->artisan('migrate:rollback', ['--step' => 24])->assertSuccessful(); // STEP 19, STEP 18, STEP 17, STEP 16, STEP 15, STEP 14, STEP 13, STEP 12, STEP 11, STEP 10 and the last one of STEP 09
        $this->assertSame([$long, 'planning'], [$project($id)['objectives'], $project($planning)['status']]);
    }

    public function test_old_sites_keep_their_type_status_and_place_and_the_step_can_be_undone(): void
    {
        $user = $this->user();
        $project = $this->research('AAA', $user)['project'];
        $site = fn (string $code) => (array) DB::table('sampling_sites')->where('site_code', $code)->first();
        foreach ([
            ['OLD', 'reservoir', 'water', 'decommissioned', null], ['BED', 'river', 'sediment', 'active', null], ['SOIL', 'lake', 'soil', 'active', null],
            ['GONE', 'pond', 'water', 'inactive', now()], ['FIELD', 'agricultural_field', 'soil', 'active', null],
        ] as [$code, $type, $medium, $status, $deleted]) {
            $this->insert('sampling_sites', ['project_id' => $project, 'site_name' => $code, 'site_code' => $code, 'site_type' => $type, 'sampling_environment' => $medium, 'latitude' => 23.7104123, 'longitude' => 90.4, 'country' => 'BD', 'city' => 'Savar', 'site_status' => $status, 'created_by' => $user, 'deleted_at' => $deleted]);
        }
        $before = DB::table('sampling_sites')->orderBy('id')->get(['site_code', 'site_type', 'sampling_environment', 'site_status']);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame([['other', 'Reservoir', 'inactive'], ['riverbed', null, 'active'], ['other', 'Lake', 'active'], ['pond', null, 'archived'], ['agricultural_field', null, 'active']],
            array_map(fn ($code) => [$site($code)['site_type'], $site($code)['type_description'], $site($code)['site_status']], ['OLD', 'BED', 'SOIL', 'GONE', 'FIELD']));
        $this->assertSame([null, 'inactive', 'Savar'], [$site('GONE')['deleted_at'], $site('GONE')['status_before_archive'], $site('GONE')['village']]);
        $this->assertEqualsWithDelta(23.7104123, (float) $site('OLD')['latitude'], 1e-9);
        $this->assertSame([$site('OLD')['id']], DB::table('site_notes')->pluck('sampling_site_id')->all());

        $this->artisan('migrate:rollback', ['--step' => 23])->assertSuccessful();
        $this->assertEquals($before, DB::table('sampling_sites')->orderBy('id')->get(['site_code', 'site_type', 'sampling_environment', 'site_status']));
        $this->assertNotNull($site('GONE')['deleted_at']);
    }

    public function test_the_check_only_reports(): void
    {
        $user = $this->user();
        $a = $this->research('AAA', $user);
        $b = $this->research('BBB', $user);
        $this->artisan('migrate')->assertSuccessful();
        Schema::disableForeignKeyConstraints();
        DB::table('research_notes')->insert(['organization_id' => $a['organization'], 'project_id' => $b['project'], 'user_id' => $user, 'title' => 'x', 'content' => 'x', 'note_type' => 'other', 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();
        DB::table('organization_members')->where('organization_id', $b['organization'])->delete();

        $this->artisan('metalindex:check-tenancy')->expectsOutputToContain('Nothing was changed')->assertFailed();
        $this->assertSame($a['organization'], (int) DB::table('research_notes')->value('organization_id'));
    }
}
