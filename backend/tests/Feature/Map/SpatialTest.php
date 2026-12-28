<?php

namespace Tests\Feature\Map;

use App\Models\SamplingSite;
use App\Services\Map\LayerFeatures;
use App\Support\Map\Box;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Order of the axes, inside and outside, distances and areas. The expected numbers were worked out by hand. */
class SpatialTest extends MapTestCase
{
    private const POINT = "ST_GeomFromText(?, 4326, 'axis-order=long-lat')";

    public function test_mysql_reads_and_writes_the_axes_as_we_use_them(): void
    {
        // Without the option MySQL takes the latitude first and would refuse a longitude there above 90.
        $row = DB::selectOne("SELECT ST_Longitude(p) AS lng, ST_Latitude(p) AS lat, ST_AsGeoJSON(p) AS json, ST_AsText(p) AS plain FROM (SELECT ST_GeomFromWKB(?, 4326, 'axis-order=long-lat') AS p) t", ["\1".pack('V', 1).pack('ee', 90.4, 23.7)]);
        $this->assertEqualsWithDelta([90.4, 23.7], [$row->lng, $row->lat], 1e-9);
        $this->assertSame([90.4, 23.7], json_decode($row->json)->coordinates);
        $this->assertSame('POINT(23.7 90.4)', $row->plain);
    }

    public function test_a_place_keeps_its_axes_from_the_file_to_the_map(): void
    {
        $id = $this->published();
        $place = DB::table('map_features')->where('source_id', null)->where('name', 'Well 1')->selectRaw('ST_Longitude(geom) AS lng, ST_Latitude(geom) AS lat')->first();
        $this->assertEqualsWithDelta([90.4074423, 23.7104123], [$place->lng, $place->lat], 1e-7);
        $this->assertSame([90.407442, 23.710412], $this->shapes($id)->assertOk()->json('data.features.0.geometry.coordinates'));
        // The generated column of the sites, too.
        $site = $this->site(['latitude' => 23.7104123, 'longitude' => 90.4074423]);
        $this->assertEqualsWithDelta(90.4074423, DB::table('sampling_sites')->where('id', $site->id)->selectRaw('ST_Longitude(location) AS lng')->value('lng'), 1e-7);
    }

    /** One square from 90.1 to 90.3, with a hole from 90.18 to 90.22. */
    #[DataProvider('places')]
    public function test_inside_holes_and_edges(float $lng, float $lat, bool $inside): void
    {
        $area = self::box(90.1, 23.1, 90.3, 23.3);
        $area['coordinates'][] = [[90.18, 23.18], [90.18, 23.22], [90.22, 23.22], [90.22, 23.18], [90.18, 23.18]];
        $this->system('admin_district', [['geometry' => $area, 'name' => 'A', 'code' => '3001']]);
        $this->site(['latitude' => $lat, 'longitude' => $lng]);
        $this->actingAs($this->viewer);
        $this->ask('GET', '/map/extent?admin_area=district:3001')->assertOk()->assertJsonPath('data.total', $inside ? 1 : 0);
    }

    public static function places(): array
    {
        return [
            'inside' => [90.15, 23.15, true], 'in the hole' => [90.2, 23.2, false], 'outside' => [90.31, 23.2, false],
            // MySQL: a point on the outline is not inside.
            'on the western edge' => [90.1, 23.2, false], 'just inside that edge' => [90.1001, 23.2, true], 'on the corner' => [90.1, 23.1, false],
        ];
    }

    public function test_distances_and_areas_are_metric_on_the_earth(): void
    {
        $metres = fn (string $a, string $b) => DB::selectOne('SELECT ST_Distance('.self::POINT.', '.self::POINT.') AS m', [$a, $b])->m;
        // One hundredth of a degree at 23.7 north on WGS 84: 1107.5 m north, 1019.9 m east.
        $this->assertEqualsWithDelta(1107.5, $metres('POINT(90 23.695)', 'POINT(90 23.705)'), 0.5);
        $this->assertEqualsWithDelta(1019.9, $metres('POINT(90 23.7)', 'POINT(90.01 23.7)'), 0.5);
        // To a road that runs north, not to its nearest corner.
        $this->assertEqualsWithDelta(1019.9, $metres('POINT(90.01 23.7)', 'LINESTRING(90 23, 90 24)'), 1);
        // From inside an area: nothing.
        $this->assertSame(0.0, (float) $metres('POINT(90.5 23.5)', 'POLYGON((90 23, 91 23, 91 24, 90 24, 90 23))'));
        // A box of a hundredth of a degree: 1107.5 m x 1019.9 m.
        $area = DB::selectOne('SELECT ST_Area('.self::POINT.') AS a', ['POLYGON((90 23.695, 90.01 23.695, 90.01 23.705, 90 23.705, 90 23.695))'])->a;
        $this->assertEqualsWithDelta(1107.5 * 1019.9, $area, 2000);
    }

    public function test_only_shapes_in_the_shown_part_and_large_enough_are_sent(): void
    {
        $layer = $this->system('industrial', [
            ['geometry' => self::box(90.1, 23.1, 90.2, 23.2), 'name' => 'Large'], ['geometry' => self::box(90.15, 23.15, 90.1503, 23.1503), 'name' => 'Small'],
            ['geometry' => self::box(90.8, 23.8, 90.9, 23.9), 'name' => 'Far away'],
        ]);
        $this->actingAs($this->viewer);
        $names = fn (string $bbox, int $zoom) => $this->shapes($layer->id, $bbox, $zoom)->assertOk()->json('data.features.*.properties.name');
        $this->assertSame(['Large', 'Small'], $names('90,23,90.5,23.5', 16));
        $this->assertSame(['Large'], $names('90,23,90.5,23.5', 9));
        $this->assertSame(['Large', 'Far away'], $names('90,23,91,24', 9));
        $this->assertSame([], $names('90.4,23.4,90.5,23.5', 16));
        // The map can start inside a large shape without showing any of its corners.
        $this->assertSame(['Large'], $names('90.11,23.11,90.12,23.12', 16));
    }

    public function test_both_ways_to_find_shapes_use_an_index(): void
    {
        $layer = $this->system('roads', array_map(fn (int $i) => ['geometry' => ['type' => 'LineString', 'coordinates' => [[90 + $i / 1000, 23], [90 + $i / 1000, 23.001]]]], range(1, 300)));
        $box = Box::parse('90.05,23,90.06,23.01');
        $spatial = DB::select("EXPLAIN SELECT id FROM map_features FORCE INDEX (map_features_geom_spatial) WHERE map_layer_version_id = ? AND MBRIntersects(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat'))", [$layer->current_version_id, $box->wkt()])[0];
        $this->assertSame(['map_features_geom_spatial', 'range'], [$spatial->key, $spatial->type]);
        $shown = DB::select('EXPLAIN SELECT id, from_zoom, size FROM map_features FORCE INDEX (map_features_shown_index) WHERE map_layer_version_id = ? AND from_zoom <= 9 AND west <= 91 AND east >= 90 AND south <= 24 AND north >= 23', [$layer->current_version_id])[0];
        $this->assertSame('map_features_shown_index', $shown->key);
        $this->assertStringContainsString('Using index', $shown->Extra);
        $sites = DB::select("EXPLAIN SELECT id FROM sampling_sites WHERE MBRIntersects(location, ST_GeomFromText(?, 4326, 'axis-order=long-lat'))", [$box->wkt()])[0];
        $this->assertStringContainsString('location', (string) $sites->possible_keys);
    }

    public function test_a_cut_answer_says_so_and_keeps_the_largest(): void
    {
        config(['map.limits.features' => 2]);
        $layer = $this->system('industrial', [['geometry' => self::box(90.1, 23.1, 90.11, 23.11), 'name' => 'S'], ['geometry' => self::box(90.1, 23.1, 90.4, 23.4), 'name' => 'L'], ['geometry' => self::box(90.1, 23.1, 90.2, 23.2), 'name' => 'M']]);
        $this->actingAs($this->viewer);
        $answer = $this->shapes($layer->id)->assertJsonPath('meta.truncated', true)->assertJsonPath('meta.shown', 2);
        $this->assertSame(['L', 'M'], $answer->json('data.features.*.properties.name'));
    }

    public function test_a_drawn_outline_filters_sites(): void
    {
        $this->site(['latitude' => 23.5, 'longitude' => 90.5]);
        $this->site(['latitude' => 23.9, 'longitude' => 90.9]);
        $this->actingAs($this->viewer);
        $this->ask('GET', '/map/extent?drawn='.urlencode('90.4,23.4;90.6,23.4;90.6,23.6;90.4,23.6'))->assertOk()->assertJsonPath('data.total', 1);
        $this->ask('GET', '/map/extent?drawn='.urlencode('90.4,23.4;90.6,23.6;90.6,23.4;90.4,23.6'))->assertUnprocessable();
        $this->ask('GET', '/map/extent?drawn='.urlencode('90.4,23.4;1 OR 1=1'))->assertUnprocessable();
        $this->assertSame(2, SamplingSite::query()->count());
        $this->assertNull(app(LayerFeatures::class)->area('district:none'));
    }
}
