<?php

namespace Tests\Feature\Map;

/** Test country: 90 to 91 degrees east, 23 to 24 north. 0.01 degrees near 23.5: 1107.5 m north, 1021.4 m east. */
class SurroundingsTest extends MapTestCase
{
    private function row(array $data, string $key): array
    {
        return collect($data['nearest'])->firstWhere('key', $key);
    }

    private function ask2(int $site, int $radius = 1000): array
    {
        return $this->ask('GET', "/sites/{$site}/surroundings?radius={$radius}")->assertOk()->json('data');
    }

    public function test_distances_areas_and_what_is_inside_the_circle(): void
    {
        $this->country();
        $this->system('admin_district', [['geometry' => self::box(90, 23, 90.6, 24), 'name' => 'West', 'code' => '3001'], ['geometry' => self::box(90.6, 23, 91, 24), 'name' => 'East', 'code' => '3002']]);
        $line = fn (float $lng) => ['type' => 'LineString', 'coordinates' => [[$lng, 23.1], [$lng, 23.9]]];
        $this->system('waterways', [['geometry' => $line(90.505), 'name' => 'Near river', 'class' => 'river', 'source_class' => 'river'], ['geometry' => $line(90.55), 'name' => 'Far river', 'class' => 'river', 'source_class' => 'river'], ['geometry' => $line(90.501), 'name' => 'Ditch', 'class' => 'drain', 'source_class' => 'drain']]);
        $this->system('industrial', [['geometry' => self::box(90.8, 23.4, 90.9, 23.6), 'name' => null]]);
        $this->system('land_use', [['geometry' => self::box(90.4, 23.4, 90.6, 23.6), 'class' => 'agriculture', 'source_class' => 'farmland']]);
        $this->system('farmland', [['geometry' => self::box(90.4, 23.4, 90.6, 23.6), 'class' => 'farmland']]);
        $this->system('roads', []  ?: [['geometry' => ['type' => 'LineString', 'coordinates' => [[90.1, 23.1], [90.2, 23.1]]], 'class' => 'path', 'source_class' => 'track']]);
        $site = $this->site(['latitude' => 23.5, 'longitude' => 90.5]);
        $this->actingAs($this->viewer);
        $data = $this->ask2($site->id);

        $river = $this->row($data, 'river');
        $this->assertSame(['found', 'Near river', 1], [$river['state'], $river['name'], $river['within']]);
        $this->assertEqualsWithDelta(510.7, $river['distance_m'], 1);
        $this->assertSame(['2024', 'Test data'], [$river['layer']['data_date'], $river['layer']['source']]);
        $this->assertSame('Ditch', $this->row($data, 'canal')['name']);
        // 0.3 degrees east, outside the circle: found all the same.
        $this->assertEqualsWithDelta(30_640, $this->row($data, 'industrial')['distance_m'], 40);
        $this->assertSame(0, $this->row($data, 'industrial')['within']);
        // The site lies in the field.
        $this->assertEquals(0, $this->row($data, 'farmland')['distance_m']);
        $this->assertSame(['Agriculture', 'farmland'], [$data['land_use']['class'], $data['land_use']['source_class']]);
        $this->assertSame('West', collect($data['areas'])->firstWhere('key', 'district')['name']);
        // Only a track is known, which is no road: the layer is there and has none. No lake layer at all: no data.
        $this->assertSame('none', $this->row($data, 'road')['state']);
        $this->assertSame(['no_data', null], [$this->row($data, 'lake')['state'], $this->row($data, 'lake')['within']]);
        $this->assertSame(2, $this->row($this->ask2($site->id, 5000), 'river')['within'] + 1);
        $this->ask('GET', "/sites/{$site->id}/surroundings?radius=7")->assertUnprocessable();
    }

    /** MySQL cannot sort rows with an outline that is larger than its sort buffer (256 kB), like the border of a real country. */
    public function test_very_large_outlines_are_measured_too(): void
    {
        $ring = [];
        for ($i = 0; $i < 30_000; $i++) {
            $ring[] = [90.5 + 0.4 * cos(-2 * M_PI * $i / 30_000), 23.5 + 0.4 * sin(-2 * M_PI * $i / 30_000)];
        }
        $large = ['type' => 'Polygon', 'coordinates' => [[...array_reverse($ring), $ring[29_999]]]];
        $this->system('admin_country', [['geometry' => $large, 'name' => 'Test country', 'code' => 'T']]);
        $this->system('land_use', [['geometry' => $large, 'class' => 'agriculture'], ['geometry' => self::box(90.49, 23.49, 90.51, 23.51), 'class' => 'forest']]);
        $this->system('water_bodies', [['geometry' => $large, 'name' => 'Large lake'], ['geometry' => self::box(90.505, 23.49, 90.51, 23.51), 'name' => 'Pond']]);
        $site = $this->site(['latitude' => 23.5, 'longitude' => 90.5]);
        $this->actingAs($this->viewer);
        $data = $this->ask2($site->id);

        $this->assertSame([true, 'Forest'], [$data['covered'], $data['land_use']['class']]);
        $this->assertSame(['Large lake', 2], [$this->row($data, 'lake')['name'], $this->row($data, 'lake')['within']]);
    }

    public function test_outside_the_covered_area_there_is_no_data(): void
    {
        $this->country();
        $this->system('waterways', [['geometry' => ['type' => 'LineString', 'coordinates' => [[90.99, 23.1], [90.99, 23.9]]], 'class' => 'river', 'name' => 'Border river']]);
        $site = $this->site(['latitude' => 23.5, 'longitude' => 91.01]);
        $this->actingAs($this->viewer);
        $data = $this->ask2($site->id, 5000);
        $this->assertFalse($data['covered']);
        // The river is 2 km away, but nobody knows whether a nearer one is missing.
        $this->assertSame(['no_data', null, null], [$this->row($data, 'river')['state'], $this->row($data, 'river')['distance_m'], $this->row($data, 'river')['within']]);
        $this->assertSame('no_data', $data['land_cover']['state']);
    }

    public function test_a_moved_site_and_a_new_layer_are_measured_again(): void
    {
        $this->country();
        $river = fn (float $lng) => [['geometry' => ['type' => 'LineString', 'coordinates' => [[$lng, 23.1], [$lng, 23.9]]], 'class' => 'river']];
        $this->system('waterways', $river(90.51));
        $site = $this->site(['latitude' => 23.5, 'longitude' => 90.5]);
        $this->actingAs($this->viewer);
        $distance = fn () => $this->row($this->ask2($site->id), 'river')['distance_m'];
        $first = $distance();
        $this->assertEqualsWithDelta(1021.4, $first, 1);
        $this->assertSame($first, $distance());
        $this->inOrganization($this->org, fn () => $site->update(['longitude' => 90.505]));
        $this->assertEqualsWithDelta(510.7, $distance(), 1);
        $this->system('waterways', $river(90.506));
        $this->assertEqualsWithDelta(102.1, $distance(), 1);
    }

    public function test_layers_of_the_project_count_but_not_those_of_others(): void
    {
        $this->country();
        $this->published();
        $site = $this->site(['latitude' => 23.7104123, 'longitude' => 90.4084423]);
        $this->actingAs($this->viewer);
        $layers = $this->ask2($site->id)['project_layers'];
        $this->assertSame([['Wells', 'found', 1]], array_map(fn (array $l) => [$l['name'], $l['state'], $l['within']], $layers));
        $this->assertEqualsWithDelta(102.0, $layers[0]['distance_m'], 1);
        $far = $this->site(['latitude' => 23.2, 'longitude' => 90.9]);
        $this->assertSame('no_data', $this->ask2($far->id)['project_layers'][0]['state']);
        $this->actingAs($this->newcomer());
        $this->ask('GET', "/sites/{$site->id}/surroundings")->assertNotFound();
    }
}
