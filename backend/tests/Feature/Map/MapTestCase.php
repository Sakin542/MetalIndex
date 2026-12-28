<?php

namespace Tests\Feature\Map;

use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Models\Project;
use App\Services\Map\LayerLoader;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Projects\ProjectTestCase;
use Throwable;

/**
 * Maps need the spatial functions of MySQL, so these tests always run there, in the
 * database metalindex_testing (MAP_TEST_DATABASE). They are skipped when it is not reachable.
 * All shapes are made up: a test country from 90 to 91 degrees east and 23 to 24 north.
 */
abstract class MapTestCase extends ProjectTestCase
{
    private static bool $migrated = false;

    protected const COUNTRY = [90.0, 23.0, 91.0, 24.0];

    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'mysql') {
            $name = env('MAP_TEST_DATABASE', 'metalindex_testing');
            str_ends_with($name, '_testing') || $this->fail('Map tests only run in a database whose name ends with _testing.');
            config(['database.default' => 'mysql', 'database.connections.mysql.database' => $name]);
            DB::purge('mysql');
        }
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $this->markTestSkipped('MySQL with the database metalindex_testing is not reachable.');
        }
    }

    /** Whether MySQL is migrated is remembered apart from the SQLite of the other tests. */
    protected function refreshTestDatabase()
    {
        [$others, RefreshDatabaseState::$migrated] = [RefreshDatabaseState::$migrated, self::$migrated];
        try {
            parent::refreshTestDatabase();
        } finally {
            self::$migrated = RefreshDatabaseState::$migrated;
            RefreshDatabaseState::$migrated = $others;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array<string, mixed> */
    protected static function box(float $w, float $s, float $e, float $n): array
    {
        return ['type' => 'Polygon', 'coordinates' => [[[$w, $s], [$e, $s], [$e, $n], [$w, $n], [$w, $s]]]];
    }

    /** A published system layer. @param  list<array<string, mixed>>  $shapes */
    protected function system(string $code, array $shapes, array $values = []): MapLayer
    {
        return TenantContext::current()->platform(function () use ($code, $shapes, $values) {
            $layer = MapLayer::query()->firstWhere('code', $code) ?? new MapLayer;
            $layer->fill(['name' => ucfirst($code), 'category' => 'other', 'source' => 'Test data', 'license' => 'Test license', 'attribution' => 'Test data', 'data_date' => '2024', ...$values]);
            $layer->forceFill(['code' => $code, 'status' => 'published'])->save();
            app(LayerLoader::class)->load($layer, $this->newVersion($layer), $shapes);

            return $layer->refresh();
        });
    }

    protected function newVersion(MapLayer $layer): MapLayerVersion
    {
        return $layer->versions()->create(['number' => $layer->versions()->count() + 1, 'status' => 'waiting']);
    }

    protected function country(): MapLayer
    {
        return $this->system('admin_country', [['geometry' => self::box(...self::COUNTRY), 'name' => 'Testland', 'code' => 'BD']]);
    }

    /** @param  list<array<string, mixed>>  $features */
    protected function geojson(array $features, string $name = 'test-data.geojson'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, json_encode(['type' => 'FeatureCollection', 'features' => array_map(fn (array $f) => ['type' => 'Feature', 'properties' => $f[1] ?? [], 'geometry' => $f[0]], $features)]));
    }

    protected function upload(array $values = [], ?UploadedFile $file = null, ?Project $project = null): TestResponse
    {
        $project ??= $this->project;

        return $this->post(self::API."/projects/{$project->id}/map/layers", ['name' => 'Wells', 'category' => 'water', 'file' => $file ?? $this->geojson([[['type' => 'Point', 'coordinates' => [90.4074423, 23.7104123]], ['name' => 'Well 1', 'depth' => 30]]]), ...$values],
            ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
    }

    /** Uploaded by the manager and published. */
    protected function published(array $values = [], ?UploadedFile $file = null): int
    {
        $this->actingAs($this->manager);
        $id = $this->upload(['source' => 'Field work', 'license' => 'CC BY 4.0', 'attribution' => 'River team', ...$values], $file)->assertCreated()->json('data.id');
        $this->ask('POST', "/map/layers/{$id}/publish")->assertOk();

        return $id;
    }

    protected function shapes(int $layer, string $bbox = '90,23,91,24', int $zoom = 16): TestResponse
    {
        return $this->ask('GET', "/map/layers/{$layer}/features?bbox={$bbox}&zoom={$zoom}");
    }
}
