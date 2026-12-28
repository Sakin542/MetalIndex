<?php

namespace Tests\Feature\Spatial;

use App\Events\SpatialAnalysisChanged;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Map\MapTestCase;

/** Analyses that use map layers and the study area, on MySQL. All shapes are made up. */
class SpatialLayersTest extends MapTestCase
{
    use MakesAnalyses;

    /** One degree of latitude at 23.75 north on WGS 84, in metres. */
    private const DEGREE = 110755.0;

    public function test_buffers_count_each_site_once_and_measure_from_the_edge_of_the_shape(): void
    {
        // Two overlapping factories. Three wells north of them, straight above the edge at 23.70.
        $this->system('industrial', [['geometry' => self::box(90.30, 23.69, 90.41, 23.70), 'name' => 'A'], ['geometry' => self::box(90.39, 23.69, 90.50, 23.70), 'name' => 'B']]);
        foreach ([400 => 10.0, 900 => 20.0, 1900 => 30.0, 4000 => 40.0] as $metres => $value) {
            $this->measured($this->site(['latitude' => 23.70 + $metres / self::DEGREE, 'longitude' => 90.40]), $value);
        }
        $data = $this->answer($this->analysis('buffers', ['around' => 'industrial', 'rings' => [500, 1000, 2000], 'land_use' => false]));

        $this->assertSame([1, 1, 1], array_column($data['result']['rings'], 'count'));
        $this->assertEquals([10, 20, 30], array_column($data['result']['rings'], 'mean'));
        $this->assertSame([3, 1], [$data['result']['compare']['inside']['count'], $data['result']['compare']['outside']['count']]);
        foreach ([400, 900, 1900, 4000] as $i => $metres) {
            $this->assertEqualsWithDelta($metres, $data['result']['distances'][$i], $metres * 0.001 + 0.5);
        }
        $this->assertSame('Test data', $data['data']['layers']['industrial']['source']);
        $this->assertSame('2024', $data['data']['layers']['industrial']['data_date']);
    }

    public function test_the_distance_to_a_river_is_a_straight_line_with_the_source_of_the_layer(): void
    {
        $this->system('waterways', [['geometry' => ['type' => 'LineString', 'coordinates' => [[90.0, 23.72], [91.0, 23.72]]], 'name' => 'Test River', 'class' => 'river']]);
        $this->wells(10, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
        $data = $this->answer($this->analysis('distance', ['targets' => ['river'], 'search' => 10000]));

        $river = $data['result']['targets'][0];
        $this->assertSame(['river', 10, 'Test River'], [$river['key'], $river['found'], $river['names'][0]]);
        $this->assertEqualsWithDelta(0.03 * self::DEGREE, $river['metres'][0], 5);
        $this->assertGreaterThan(0, $river['rho']);
        $this->assertStringContainsString('does not prove', implode(' ', $data['data']['notes']));
        $this->assertEqualsWithDelta(0.0045 * self::DEGREE, $data['result']['neighbours']['min'], 15);

        $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'No lake', 'kind' => 'distance', 'filters' => self::filters(), 'settings' => ['targets' => ['lake']]])
            ->assertUnprocessable();
    }

    public function test_estimates_stop_at_the_study_area_and_its_holes_and_zones_add_up(): void
    {
        $this->system('admin_district', [['geometry' => self::box(90.0, 23.0, 90.41, 24.0), 'name' => 'West', 'code' => 'W'], ['geometry' => self::box(90.41, 23.0, 91.0, 24.0), 'name' => 'East', 'code' => 'E']]);
        $area = self::box(90.399, 23.749, 90.421, 23.7680);
        $area['coordinates'][] = array_reverse(self::box(90.408, 23.756, 90.412, 23.760)['coordinates'][0]);
        $this->actingAs($this->manager)->ask('PUT', "{$this->path}/study-area", ['name' => 'Area', 'country' => 'BD', 'boundary' => $area, 'version' => $this->project->studyArea()->value('version')])->assertOk();
        $this->wells(25);
        $settings = ['cell' => 50, 'limit' => ['from' => 'custom', 'values' => [8, 16], 'reason' => 'Test', 'source' => 'Test']];
        $data = $this->answer($this->analysis('zones', $settings));

        $this->assertSame('study_area', $data['data']['area']);
        $grid = $data['result']['grid'];
        $middle = fn (float $metres, float $start) => (int) floor(($metres - $start) / $grid['cell']);
        // The hole lies in the middle of the area, which is the centre of the projection.
        [$lng, $lat] = $data['data']['projection']['centre'];
        $x = (90.410 - $lng) * self::DEGREE * cos(deg2rad(23.758)) * 1.0045;
        $y = (23.758 - $lat) * self::DEGREE;
        $this->assertNull($grid['values'][$middle($y, $grid['y0']) * $grid['nx'] + $middle($x, $grid['x0'])]);
        $filled = count(array_filter($grid['values'], fn ($v) => $v !== null));
        $this->assertEqualsWithDelta($filled * 0.0025, $data['result']['covered_km2'], 1e-6);
        $this->assertEqualsWithDelta($data['result']['covered_km2'], array_sum(array_column($data['result']['zones'], 'km2')), 1e-6);
        $this->assertSame(25, array_sum(array_column($data['result']['zones'], 'sites_measured')));
        $byDistrict = 0;
        foreach ($data['result']['zones'] as $zone) {
            $byDistrict += array_sum(array_column($zone['areas'], 'km2'));
        }
        $this->assertEqualsWithDelta($data['result']['covered_km2'], $byDistrict, 0.001);
    }

    public function test_a_new_version_of_a_layer_updates_only_the_analyses_that_use_it(): void
    {
        $line = fn (float $lat) => [['geometry' => ['type' => 'LineString', 'coordinates' => [[90.0, $lat], [91.0, $lat]]], 'name' => 'Test River', 'class' => 'river']];
        $this->system('waterways', $line(23.72));
        $this->wells(6);
        $distance = $this->analysis('distance', ['targets' => ['river'], 'search' => 20000]);
        $other = $this->analysis();
        $this->live($this->manager);

        $this->system('waterways', $line(23.70));

        $this->assertSame([2, 1], [$distance->refresh()->currentVersion->number, $other->refresh()->currentVersion->number]);
        $this->assertEqualsWithDelta(0.05 * self::DEGREE, $this->answer($distance)['result']['targets'][0]['metres'][0], 10);
        Event::assertDispatched(SpatialAnalysisChanged::class, fn (SpatialAnalysisChanged $e) => $e->id === $distance->id);
        Event::assertNotDispatched(SpatialAnalysisChanged::class, fn (SpatialAnalysisChanged $e) => $e->id === $other->id);
    }

    public function test_an_uploaded_layer_of_the_project_can_be_used_and_the_options_name_its_source(): void
    {
        $this->wells(5);
        $id = $this->published(['name' => 'Tube wells'], $this->geojson([[['type' => 'Point', 'coordinates' => [90.40, 23.75]], ['name' => 'Well 1']]]));
        $layers = $this->ask('GET', "{$this->path}/spatial-options")->assertOk()->json('data.layers');
        $this->assertSame(["layer:{$id}"], array_column($layers, 'key'));
        $this->assertSame('Field work', $layers[0]['source']['source']);
        $data = $this->answer($this->analysis('distance', ['targets' => ["layer:{$id}"]]));
        $this->assertEqualsWithDelta(0, $data['result']['targets'][0]['metres'][0], 0.2);
    }
}
