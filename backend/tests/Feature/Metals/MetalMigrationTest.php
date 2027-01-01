<?php

namespace Tests\Feature\Metals;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** STEP 18 on a database that already has metals, limits, rules, results and projects. */
class MetalMigrationTest extends TestCase
{
    use DatabaseMigrations;

    /** The three migrations of STEP 18 and the two of STEP 19, which come after them. */
    private const STEPS = 5;

    private const TABLES = ['heavy_metals', 'standard_limits', 'preservation_rules', 'projects', 'measurements', 'samples'];

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId([...$values, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(array $columns): array
    {
        return array_map(fn (string $t) => DB::table($t)->orderBy('id')->get($columns[$t])->map(fn ($r) => (array) $r)->all(), array_combine(self::TABLES, self::TABLES));
    }

    public function test_every_id_limit_rule_project_and_result_stays(): void
    {
        $this->artisan('migrate:rollback', ['--step' => self::STEPS])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('heavy_metals', 'cas_number'));

        $metals = [];
        foreach ([['Pb', 'Lead', 82, 207.2, 'Post-transition metal', 5], ['Cr', 'Chromium (total)', 24, 51.9961, 'Transition metal', 7], ['As', 'Arsenic', 33, 75.5, 'Metalloid', 11], ['CrVI', 'Chromium VI (hexavalent)', null, 51.9961, 'Transition metal', 20]] as [$symbol, $name, $number, $mass, $group, $id]) {
            $metals[$symbol] = $this->insert('heavy_metals', ['id' => $id, 'symbol' => $symbol, 'name' => $name, 'atomic_number' => $number, 'atomic_mass' => $mass, 'chemical_group' => $group, 'is_active' => true]);
        }
        $user = $this->insert('users', ['name' => 'Old User', 'email' => 'old@example.test', 'password' => 'x', 'status' => 'active']);
        $organization = $this->insert('organizations', ['name' => 'AAA', 'code' => 'AAA', 'slug' => 'aaa', 'organization_type' => 'university', 'country' => 'BD', 'status' => 'active']);
        $project = $this->insert('projects', ['organization_id' => $organization, 'name' => 'River', 'project_code' => 'P-1', 'status' => 'active', 'project_manager_id' => $user, 'target_metals' => json_encode([7, 20])]);
        $site = $this->insert('sampling_sites', ['organization_id' => $organization, 'project_id' => $project, 'site_name' => 'Bridge', 'site_code' => 'ST-1', 'site_type' => 'river', 'sampling_environment' => 'water', 'country' => 'BD', 'site_status' => 'active', 'latitude' => 23.7, 'longitude' => 90.4, 'created_by' => $user]);
        $sample = $this->insert('samples', ['organization_id' => $organization, 'project_id' => $project, 'sampling_site_id' => $site, 'sample_code' => 'S-1', 'sample_type' => 'surface_water', 'collection_date' => '2026-02-01', 'status' => 'collected', 'collected_by' => $user]);
        $laboratory = $this->insert('laboratories', ['organization_id' => $organization, 'name' => 'Lab', 'laboratory_code' => 'L-1', 'country' => 'BD']);
        $method = $this->insert('analytical_methods', ['name' => 'ICP-MS', 'method_code' => 'M-1', 'technique' => 'ICP-MS']);
        $this->insert('measurements', ['analytical_method_id' => $method, 'organization_id' => $organization, 'sample_id' => $sample, 'heavy_metal_id' => 20, 'laboratory_id' => $laboratory, 'measured_value' => 0.01, 'unit' => 'mg/L', 'measurement_date' => '2026-02-03', 'analyst_id' => $user]);
        $standard = $this->insert('standards', ['name' => 'WHO', 'issuing_authority' => 'WHO', 'standard_type' => 'who']);
        foreach ($metals as $id) {
            $this->insert('standard_limits', ['standard_id' => $standard, 'heavy_metal_id' => $id, 'environmental_medium' => 'water', 'limit_value' => 0.01, 'unit' => 'mg/L']);
        }
        $columns = array_combine(self::TABLES, array_map(Schema::getColumnListing(...), self::TABLES));
        $before = $this->rows($columns);

        $this->artisan('migrate')->assertSuccessful();
        $this->assertEquals($before, $this->rows($columns));
        $this->assertSame([7, null], [(int) DB::table('heavy_metals')->where('id', 20)->value('parent_id'), DB::table('heavy_metals')->where('id', 7)->value('parent_id')]);
        $this->assertSame(['metalloid', 'metal'], [DB::table('heavy_metals')->where('id', 11)->value('type'), DB::table('heavy_metals')->where('id', 5)->value('type')]);
        $this->assertSame([1, 4], [(int) DB::table('measurements')->value('metal_version'), DB::table('metal_versions')->where('version', 1)->count()]);

        // The sources arrive: the same IDs, and a weight that a person had typed stays.
        $this->artisan('metalindex:install-metals')->assertSuccessful();
        $this->assertSame($metals, DB::table('heavy_metals')->whereIn('symbol', array_keys($metals))->orderBy('id')->pluck('id', 'symbol')->all());
        $this->assertSame(13, DB::table('heavy_metals')->count());
        $this->assertSame(['75.5', null], [(string) (float) DB::table('heavy_metals')->where('id', 11)->value('atomic_mass'), DB::table('metal_values')->where(['heavy_metal_id' => 11, 'field' => 'atomic_weight'])->value('source_name')]);
        foreach (['standard_limits', 'preservation_rules', 'projects', 'measurements', 'samples'] as $table) {
            $this->assertEquals($before[$table], $this->rows($columns)[$table]);
        }
        // The result still names the metal as it was then.
        $this->assertSame([1, 2], [(int) DB::table('measurements')->value('metal_version'), (int) DB::table('heavy_metals')->where('id', 20)->value('version')]);
    }
}
