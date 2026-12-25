<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** STEP 08 on a database that already holds research data. */
class ExistingDataMigrationTest extends TestCase
{
    use DatabaseMigrations;

    /** Migrations 000014 to 000020. */
    private const STEPS = 7;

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
