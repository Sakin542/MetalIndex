<?php

namespace Tests\Feature\Map;

use App\Models\MapLayer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** metalindex:map-import with small files that look like the real ones. */
class LayerImportTest extends MapTestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'metalindex-map-'.uniqid();
        mkdir($this->folder.'/admin', recursive: true);
        config(['map.data_path' => $this->folder]);
        TenantContext::current()->enter(null);
        $this->districts([['Alpha', '3001', self::box(90, 23, 90.5, 24)], ['Beta', '3002', self::box(90.5, 23, 91, 24)]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function districts(array $rows): void
    {
        file_put_contents($this->folder.'/admin/bgd_admin2.geojson', json_encode(['type' => 'FeatureCollection', 'features' => array_map(fn (array $row) => ['type' => 'Feature', 'geometry' => $row[2], 'properties' => [
            'adm2_name' => $row[0], 'adm2_pcode' => "TST.{$row[1]}", 'adm2_srcid' => "BD{$row[1]}", 'adm1_srcid' => 'BD30',
        ]], $rows)]));
    }

    private function names(): array
    {
        $layer = MapLayer::query()->where('code', 'admin_district')->firstOrFail();

        return DB::table('map_features')->where('map_layer_version_id', $layer->current_version_id)->orderBy('name')->pluck('code', 'name')->all();
    }

    public function test_an_import_twice_changes_nothing(): void
    {
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])->expectsOutputToContain('2 shapes')->assertSuccessful();
        $layer = MapLayer::query()->with('currentVersion')->where('code', 'admin_district')->firstOrFail();
        $this->assertSame(['published', 'CC BY 3.0 IGO', 'polygon'], [$layer->status, $layer->license, $layer->geometry_type]);
        $this->assertSame(['Alpha' => '3001', 'Beta' => '3002'], $this->names());
        $this->assertSame('30', DB::table('map_features')->value('parent_code'));

        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])->expectsOutputToContain('nothing changed')->assertSuccessful();
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district'], '--force' => true])->assertSuccessful();
        $this->assertSame([1, 2], [MapLayer::query()->count(), DB::table('map_features')->count()]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'layer_imported', 'organization_id' => null]);
    }

    public function test_a_new_file_replaces_the_shapes_and_skipped_ones_are_reported(): void
    {
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])->assertSuccessful();
        $cross = ['type' => 'Polygon', 'coordinates' => [[[90, 23], [91, 24], [91, 23], [90, 24], [90, 23]]]];
        $this->districts([['Gamma', '3003', self::box(90, 23, 91, 24)], ['Crossed', '3004', $cross], ['Empty', '3005', null]]);
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])
            ->expectsOutputToContain('1 shapes, version 2')->expectsOutputToContain('1 skipped without a shape')->expectsOutputToContain('1 skipped with an outline that crosses itself')->assertSuccessful();
        $this->assertSame(['Gamma' => '3003'], $this->names());
    }

    public function test_a_failed_import_keeps_the_working_version(): void
    {
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])->assertSuccessful();
        file_put_contents($this->folder.'/admin/bgd_admin2.geojson', substr(file_get_contents($this->folder.'/admin/bgd_admin2.geojson'), 0, -150));
        $this->artisan('metalindex:map-import', ['layers' => ['admin_district']])->expectsOutputToContain('The version in use was kept')->assertFailed();
        $this->assertSame(['Alpha' => '3001', 'Beta' => '3002'], $this->names());
        $this->assertSame(2, DB::table('map_features')->count());
        $this->assertDatabaseHas('map_layer_versions', ['number' => 2, 'status' => 'failed']);
    }

    /** A small Shapefile in the format of the source. @param  list<array{array<string, string>, int, list<list<float>>}>  $rows  values, shape type, one ring or line */
    private function shapefile(string $path, array $rows): void
    {
        is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
        $fields = array_keys($rows[0][0]);
        $shp = str_pad(pack('N', 9994), 100, "\0");
        $dbf = '';
        foreach ($rows as $i => [$values, $type, $points]) {
            [$x, $y] = [array_column($points, 0), array_column($points, 1)];
            $body = pack('Ve4V3', $type, min($x), min($y), max($x), max($y), 1, count($points), 0).pack('e*', ...array_merge(...$points));
            $shp .= pack('NN', $i + 1, strlen($body) / 2).$body;
            $dbf .= ' '.implode('', array_map(fn (string $value) => str_pad($value, 20, ' ', STR_PAD_LEFT), $values));
        }
        $columns = implode('', array_map(fn (string $name) => str_pad($name, 11, "\0").'N'."\0\0\0\0".chr(20).str_repeat("\0", 15), $fields));
        file_put_contents("{$path}.shp", $shp);
        file_put_contents("{$path}.dbf", pack('CCCCVvv', 3, 0, 0, 0, count($rows), 33 + 32 * count($fields), 1 + 20 * count($fields)).str_repeat("\0", 20).$columns."\r".$dbf);
        file_put_contents("{$path}.prj", 'GEOGCS["GCS_WGS_1984",DATUM["D_WGS_1984"]]');
    }

    public function test_hydrosheds_rivers_and_catchments_keep_only_the_country_and_its_surroundings(): void
    {
        $river = fn (string $id, string $flow, string $order) => ['HYRIV_ID' => $id, 'DIS_AV_CMS' => $flow, 'UPLAND_SKM' => '1500.5', 'ORD_STRA' => '4', 'ORD_FLOW' => $order];
        $this->shapefile($this->folder.'/hydrorivers/HydroRIVERS_v10_as', [
            [$river('1', '25000.125', '2'), 3, [[89.5, 23.5], [89.6, 23.4]]], [$river('2', '0.4', '7'), 3, [[90.1, 23.1], [90.2, 23.2]]], [$river('3', '900', '4'), 3, [[120, 30], [121, 31]]],
        ]);
        $basin = fn (string $id) => ['HYBAS_ID' => $id, 'SUB_AREA' => '812.4', 'UP_AREA' => '2000.0', 'PFAF_ID' => "4{$id}"];
        $ring = fn (float $x) => [[$x, 23], [$x, 24], [$x + 1, 24], [$x + 1, 23], [$x, 23]];
        $this->shapefile($this->folder.'/hydrobasins/hybas_as_lev08_v1c', [[$basin('11'), 5, $ring(90)], [$basin('12'), 5, $ring(120)]]);

        $this->artisan('metalindex:map-import', ['layers' => ['hydro_rivers', 'catchments']])->expectsOutputToContain('hydro_rivers: 2 shapes')->expectsOutputToContain('catchments: 1 shapes')->assertSuccessful();

        $rows = DB::table('map_features')->orderBy('source_id')->get(['source_id', 'class', 'code', 'properties'])->keyBy('source_id');
        $this->assertSame(['large', 'small', null], [$rows['1']->class, $rows['2']->class, $rows['11']->class]);
        $this->assertEquals(['Mean flow, estimate' => '25,000 m³/s', 'Land drained upstream' => '1,501 km²', 'Strahler order' => 4], json_decode($rows['1']->properties, true));
        $this->assertEquals(['Area' => '812 km²', 'Area with everything upstream' => '2,000 km²'], json_decode($rows['11']->properties, true));
        $this->assertSame('0.4 m³/s', json_decode($rows['2']->properties, true)['Mean flow, estimate']);
        $this->assertSame('411', $rows['11']->code);
        $this->assertStringContainsString('World Wildlife Fund', MapLayer::query()->where('code', 'catchments')->value('attribution'));
    }

    public function test_a_catchment_that_touches_itself_in_a_corner_is_kept_whole(): void
    {
        $basin = fn (string $id) => ['HYBAS_ID' => $id, 'SUB_AREA' => '0.4', 'UP_AREA' => '2000.0', 'PFAF_ID' => $id];
        $this->shapefile($this->folder.'/hydrobasins/hybas_as_lev08_v1c', [
            [$basin('1'), 5, [[90, 23], [90, 24], [91, 24], [91, 25], [92, 25], [92, 24], [91, 24], [91, 23], [90, 23]]], // two squares that meet in a corner
            [$basin('2'), 5, [[90, 21], [90, 22], [91, 22], [90.6, 21.6], [90.6, 21.3], [90.9, 21.3], [91, 22], [91, 21], [90, 21]]], // a hole that meets the edge
        ]);
        $this->artisan('metalindex:map-import', ['layers' => ['catchments']])->expectsOutputToContain('2 shapes')->doesntExpectOutputToContain('skipped')->assertSuccessful();
        $inside = fn (float $x, float $y) => DB::table('map_features')->whereRaw("ST_Contains(geom, ST_GeomFromText('POINT({$x} {$y})', 4326, 'axis-order=long-lat'))")->pluck('source_id')->all();
        $this->assertSame([['1'], ['1'], [], ['2'], []], [$inside(90.5, 23.5), $inside(91.5, 24.5), $inside(91.5, 23.5), $inside(90.2, 21.2), $inside(90.7, 21.5)]);
        $this->assertSame('0.4 km²', json_decode(DB::table('map_features')->value('properties'), true)['Area']);
    }

    public function test_missing_files_say_what_to_do(): void
    {
        $this->artisan('metalindex:map-import', ['layers' => ['roads']])->expectsOutputToContain('metalindex:map-download osm')->assertFailed();
        $this->artisan('metalindex:map-import', ['layers' => ['heatmap']])->assertFailed();
        $this->assertDatabaseMissing('map_layers', ['code' => 'roads']);
    }
}
