<?php

namespace Tests\Feature\Database;

use App\Models\Citation;
use App\Models\DatasetVersion;
use App\Models\Project;
use App\Models\Role;
use App\Models\SamplingSite;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The STEP 05 schema: tables, columns, unique keys and soft deletes.
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function tables(): array
    {
        $tables = [
            'users', 'roles', 'permissions', 'role_user', 'permission_role', 'organizations', 'projects', 'project_user',
            'sampling_sites', 'samples', 'measurements', 'heavy_metals', 'standards', 'standard_limits', 'pollution_indices',
            'index_results', 'laboratories', 'instruments', 'analytical_methods', 'qaqc_records', 'sample_transfers',
            'reports', 'notifications', 'activity_logs', 'datasets', 'dataset_versions', 'analyses', 'analysis_versions',
            'research_notes', 'citations', 'attachments',
        ];

        return array_combine($tables, array_map(fn ($t) => [$t], $tables));
    }

    #[DataProvider('tables')]
    public function test_the_table_exists(string $table): void
    {
        $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
    }

    public function test_step_03_tables_were_renamed_not_duplicated(): void
    {
        $this->assertFalse(Schema::hasTable('metals'));
        $this->assertFalse(Schema::hasTable('legacy_standards'));
        $this->assertTrue(Schema::hasColumns('heavy_metals', ['atomic_mass', 'chemical_group', 'is_active']));
        $this->assertFalse(Schema::hasColumn('heavy_metals', 'atomic_weight'));
    }

    /** SQLite takes any length, MySQL stops in the middle of the migration. */
    public function test_index_names_are_short_enough_for_mysql(): void
    {
        $long = collect(Schema::getTables())->flatMap(fn (array $table) => array_column(Schema::getIndexes($table['name']), 'name'))->filter(fn (string $name) => strlen($name) > 64);
        $this->assertSame([], $long->values()->all());
    }

    public function test_users_table_carries_organization_profile_and_soft_deletes(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['organization_id', 'affiliation', 'profile_photo_path', 'deleted_at', 'status', 'last_login_at']));
        $this->assertFalse(Schema::hasColumn('users', 'role'), 'Roles live in role_user now');
    }

    public function test_measurements_store_units_limits_and_traceability(): void
    {
        $this->assertTrue(Schema::hasColumns('measurements', [
            'measured_value', 'value_qualifier', 'unit', 'detection_limit', 'quantification_limit',
            'measurement_uncertainty', 'replicate_number', 'validation_status', 'validated_by', 'validated_at',
        ]));
    }

    public function test_the_system_roles_exist_after_migrating(): void
    {
        $this->assertEqualsCanonicalizing(
            ['super_admin', 'admin', 'researcher', 'lab_analyst', 'project_manager', 'reviewer', 'viewer'],
            Role::pluck('slug')->all(),
        );
    }

    public function test_a_role_cannot_be_assigned_twice(): void
    {
        $user = User::factory()->create();
        $roleId = Role::where('slug', 'researcher')->value('id');

        $this->expectException(QueryException::class);
        DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $user->id]);
    }

    public function test_dataset_version_numbers_are_unique_per_dataset(): void
    {
        $version = DatasetVersion::factory()->create();

        $this->expectException(QueryException::class);
        DatasetVersion::factory()->create(['dataset_id' => $version->dataset_id, 'version_number' => 1]);
    }

    public function test_citations_are_unique_per_doi_and_project_whatever_the_spelling(): void
    {
        $citation = Citation::factory()->create(['doi' => 'https://doi.org/10.1016/J.WATRES.2020.115']);
        $this->assertSame('10.1016/j.watres.2020.115', $citation->doi);

        $this->expectException(QueryException::class);
        Citation::factory()->create(['project_id' => $citation->project_id, 'doi' => 'doi: 10.1016/j.watres.2020.115']);
    }

    public function test_archived_records_use_soft_deletes(): void
    {
        $project = Project::factory()->create();
        $site = SamplingSite::factory()->create(['project_id' => $project->id]);

        $this->useOrganization($project->organization_id);
        $project->delete();
        $site->delete();

        $this->assertSoftDeleted($project);
        $this->assertSoftDeleted($site);
        $this->assertSame(1, Project::withTrashed()->count());
        $this->assertSame(0, Project::count());
    }

    public function test_mysql_stores_a_spatial_point_for_each_site(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Spatial columns are MySQL-only; run the suite against MySQL to cover them.');
        }

        $site = SamplingSite::factory()->create(['latitude' => 23.8103, 'longitude' => 90.4125]);
        $point = DB::selectOne('SELECT ST_Latitude(location) AS lat, ST_Longitude(location) AS lng, ST_SRID(location) AS srid FROM sampling_sites WHERE id = ?', [$site->id]);

        $this->assertEqualsWithDelta(23.8103, (float) $point->lat, 1e-6);
        $this->assertEqualsWithDelta(90.4125, (float) $point->lng, 1e-6);
        $this->assertSame(4326, (int) $point->srid);
        $this->assertArrayNotHasKey('location', $site->fresh()->toArray());
    }

    public function test_mysql_rejects_impossible_coordinates(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('CHECK constraints are verified on MySQL.');
        }

        $this->expectException(QueryException::class);
        SamplingSite::factory()->create(['latitude' => 95, 'longitude' => 90]);
    }
}
