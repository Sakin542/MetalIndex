<?php

namespace Tests\Feature\Laboratory;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** STEP 19 on a database that already has laboratories, people, instruments, methods, transfers and storage. */
class MigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const STEPS = 2;

    private const TABLES = ['laboratories', 'laboratory_members', 'instruments', 'analytical_methods', 'storage_places', 'sample_transfers'];

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId([...$values, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(array $columns): array
    {
        return array_map(fn (string $t) => DB::table($t)->orderBy('id')->get($columns[$t])->map(fn ($r) => (array) $r)->all(), array_combine(self::TABLES, self::TABLES));
    }

    public function test_every_row_stays_and_old_states_get_their_new_names(): void
    {
        $this->artisan('migrate:rollback', ['--step' => self::STEPS])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('laboratory_reports'));

        $user = $this->insert('users', ['name' => 'Old User', 'email' => 'old@example.test', 'password' => 'x', 'status' => 'active']);
        $org = $this->insert('organizations', ['name' => 'AAA', 'code' => 'AAA', 'slug' => 'aaa', 'organization_type' => 'university', 'country' => 'BD', 'status' => 'active']);
        $project = $this->insert('projects', ['organization_id' => $org, 'name' => 'River', 'project_code' => 'P-1', 'status' => 'active', 'project_manager_id' => $user]);
        $open = $this->insert('laboratories', ['organization_id' => $org, 'name' => 'Lab', 'laboratory_code' => 'L-1', 'country' => 'BD', 'status' => 'active', 'accreditation_number' => 'OLD-1']);
        $closed = $this->insert('laboratories', ['organization_id' => $org, 'name' => 'Lab two', 'laboratory_code' => 'L-2', 'country' => 'BD', 'status' => 'inactive']);
        $this->insert('laboratory_members', ['organization_id' => $org, 'laboratory_id' => $open, 'user_id' => $user]);
        foreach (['operational', 'maintenance', 'calibration', 'out_of_service', 'retired'] as $n => $state) {
            $this->insert('instruments', ['organization_id' => $org, 'laboratory_id' => $open, 'name' => "I{$n}", 'instrument_code' => "I-{$n}", 'instrument_type' => 'ICP-MS', 'serial_number' => "S{$n}", 'operational_status' => $state]);
        }
        $this->insert('analytical_methods', ['organization_id' => $org, 'name' => 'ICP-MS', 'method_code' => 'M-1', 'technique' => 'ICP-MS']);
        $this->insert('storage_places', ['organization_id' => $org, 'laboratory_id' => $open, 'kind' => 'shelf', 'code' => 'S-1', 'name' => 'Shelf', 'path' => 'Shelf', 'responsible_id' => $user]);
        $this->insert('sample_transfers', ['organization_id' => $org, 'project_id' => $project, 'number' => 'T-1', 'type' => 'laboratory', 'state' => 'sent', 'transferred_by' => $user, 'to_laboratory_id' => $open, 'from_location' => 'Field']);

        $columns = array_combine(self::TABLES, array_map(Schema::getColumnListing(...), self::TABLES));
        $before = $this->rows($columns);
        $this->artisan('migrate')->assertSuccessful();
        $after = $this->rows($columns);

        $states = ['laboratories' => 'status', 'instruments' => 'operational_status'];
        foreach (self::TABLES as $table) {
            $without = fn (array $rows) => array_map(fn (array $r) => array_diff_key($r, [$states[$table] ?? '' => true]), $rows);
            $this->assertEquals($without($before[$table]), $without($after[$table]), $table);
        }
        $this->assertSame(['active', 'suspended'], array_column($after['laboratories'], 'status'));
        $this->assertSame(['available', 'maintenance', 'maintenance', 'out_of_service', 'retired'], array_column($after['instruments'], 'operational_status'));
        $member = DB::table('laboratory_members')->sole();
        $this->assertSame([$user, 'analyst'], [(int) $member->open_user_id, $member->role]);
        // Nothing is made up for them.
        $this->assertNull(DB::table('laboratories')->where('id', $closed)->value('type'));
        foreach (['accreditations', 'laboratory_methods', 'laboratory_reports', 'accreditation_bodies', 'laboratory_authorizations'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_it_stops_before_it_changes_anything_when_a_serial_number_is_there_twice(): void
    {
        $this->artisan('migrate:rollback', ['--step' => self::STEPS])->assertSuccessful();
        $org = $this->insert('organizations', ['name' => 'AAA', 'code' => 'AAA', 'slug' => 'aaa', 'organization_type' => 'university', 'country' => 'BD', 'status' => 'active']);
        $lab = $this->insert('laboratories', ['organization_id' => $org, 'name' => 'Lab', 'laboratory_code' => 'L-1', 'country' => 'BD']);
        foreach ([1, 2] as $n) {
            $this->insert('instruments', ['organization_id' => $org, 'laboratory_id' => $lab, 'name' => 'I', 'instrument_code' => "I-{$n}", 'instrument_type' => 'x', 'manufacturer' => 'Maker', 'serial_number' => 'SAME']);
        }
        $columns = Schema::getColumnListing('laboratories');
        try {
            $this->artisan('migrate')->run();
            $this->fail('The migration went on.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SAME', $e->getMessage());
        }
        $this->assertSame($columns, Schema::getColumnListing('laboratories'));
        $this->assertSame(2, DB::table('instruments')->count());
        DB::table('instruments')->where('instrument_code', 'I-2')->update(['serial_number' => 'OTHER']);
        $this->artisan('migrate')->assertSuccessful();
    }
}
