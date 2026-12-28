<?php

namespace Tests\Feature\Spatial;

use App\Models\Measurement;
use App\Models\QAQCRecord;
use App\Services\Spatial\SpatialData;
use App\Support\Spatial\AnalysisFilters;

class SpatialDataTest extends SpatialTestCase
{
    private function read(array $filters = [], bool $combine = false): array
    {
        return app(SpatialData::class)->read($this->project->id, AnalysisFilters::clean(self::filters($filters)), $combine);
    }

    public function test_only_approved_results_of_the_environment_metal_and_project_are_used(): void
    {
        $site = $this->site();
        $this->measured($site, 5);
        $this->measured($site, 50, result: ['validation_status' => 'pending']);
        $this->measured($site, 500, result: ['validation_status' => 'rejected']);
        $this->measured($site, 5000, sample: ['sample_type' => 'surface_water']);
        $this->results($this->sample(['sampling_site_id' => $site->id, 'sample_type' => 'groundwater']), ['Pb' => 7], 'mg/L');

        $this->assertSame([5.0], array_column($this->read(['site_value' => 'maximum'])['sites'], 'value'));
        // A preview adds what waits for approval, never what was rejected.
        $preview = $this->read(['site_value' => 'maximum', 'status' => 'preliminary']);
        $this->assertSame([50.0], array_column($preview['sites'], 'value'));
        $this->assertStringContainsString('Preliminary', $preview['notes'][0]);
    }

    public function test_units_are_converted_and_others_are_refused_not_hidden(): void
    {
        $this->measured($this->site(), 5);
        $this->results($this->sample(['sampling_site_id' => $this->site()->id, 'sample_type' => 'groundwater']), ['As' => 20], 'ug/L');
        $this->results($this->sample(['sampling_site_id' => $this->site()->id, 'sample_type' => 'groundwater']), ['As' => 3], 'mg/kg');

        $read = $this->read();
        $values = array_column($read['sites'], 'value');
        $this->assertCount(2, $values);
        $this->assertSame([5.0, 0.02], $values);
        $this->assertSame(1, $read['counts']['other_unit']);
        $this->assertStringContainsString('cannot be converted', implode(' ', $read['notes']));
    }

    public function test_results_below_the_detection_limit_stay_marked_and_use_the_chosen_rule(): void
    {
        $this->measured($this->site(), null, result: ['value_qualifier' => '<LOD', 'detection_limit' => 2]);
        $this->measured($this->site(), 10);

        foreach (['half' => 1.0, 'sqrt2' => 2 / sqrt(2), 'limit' => 2.0] as $rule => $value) {
            $read = $this->read(['below_limit' => $rule]);
            $this->assertEqualsWithDelta($value, $read['sites'][0]['value'], 1e-6);
            $this->assertTrue($read['sites'][0]['below']);
            $this->assertFalse($read['sites'][1]['below']);
        }
        $this->assertSame(1, $read['counts']['below_limit']);
        $this->assertStringContainsString('50 %', implode(' ', $read['notes']));
        $this->assertStringContainsString('Much of this data', implode(' ', $read['notes']));
    }

    public function test_replicates_count_once_and_quality_controls_not_at_all(): void
    {
        $site = $this->site();
        $sample = $this->measured($site, 4);
        $this->results($sample, ['As' => 6], 'mg/L', ['replicate_number' => 2]);
        $this->results($sample, ['As' => 900], 'mg/L', ['replicate_number' => 3]);
        QAQCRecord::factory()->create(['measurement_id' => Measurement::query()->latest('id')->value('id'), 'record_type' => 'blank', 'result_status' => 'pass']);
        $this->measured($site, 20, ['collection_date' => '2025-12-01']);

        $read = $this->read(['site_value' => 'mean']);
        $this->assertSame(12.5, $read['sites'][0]['value']); // (5 + 20) / 2, not (4 + 6 + 20) / 3
        $this->assertSame(2, $read['sites'][0]['n']);
        $this->assertSame(1, $read['counts']['controls']);
    }

    public function test_the_rule_for_several_results_at_one_site(): void
    {
        $site = $this->site();
        foreach (['2025-01-01' => 9, '2025-02-01' => 1, '2025-03-01' => 2] as $day => $value) {
            $this->measured($site, $value, ['collection_date' => $day]);
        }
        foreach (['latest' => 2.0, 'mean' => 4.0, 'median' => 2.0, 'maximum' => 9.0] as $rule => $value) {
            $this->assertSame($value, $this->read(['site_value' => $rule])['sites'][0]['value'], $rule);
        }
        $this->assertSame(['2025-01-01', '2025-02-01', '2025-03-01'], array_column($this->read()['sites'][0]['series'], 0));
    }

    public function test_period_months_depth_and_excluded_sites(): void
    {
        [$a, $b] = [$this->site(), $this->site()];
        $this->measured($a, 1, ['collection_date' => '2026-01-10', 'sample_depth' => 500, 'depth_unit' => 'cm']);
        $this->measured($a, 2, ['collection_date' => '2026-07-10', 'sample_depth' => 30, 'depth_unit' => 'm']);
        $this->measured($b, 3, ['collection_date' => '2026-07-31']);

        $this->assertSame([2.0, 3.0], array_column($this->read(['from' => '2026-07-01', 'to' => '2026-07-31'])['sites'], 'value'));
        $this->assertSame([1.0], array_column($this->read(['months' => [12, 1]])['sites'], 'value'));
        $deep = $this->read(['depth_from' => 0, 'depth_to' => 10]);
        $this->assertSame([1.0], array_column($deep['sites'], 'value'));
        $this->assertSame(1, $deep['counts']['without_depth']);
        $without = $this->read(['excluded' => [['site_id' => $b->id, 'reason' => 'Broken pump']]]);
        $this->assertCount(1, $without['sites']);
        $this->assertSame(1, $without['counts']['excluded_sites']);
    }

    public function test_what_should_not_be_mixed_is_named(): void
    {
        $this->measured($this->site(), 1, ['collection_date' => '2026-01-10', 'sample_depth' => 5, 'depth_unit' => 'm']);
        $this->measured($this->site(), 2, ['collection_date' => '2026-07-10', 'sample_depth' => 50, 'depth_unit' => 'm']);
        $this->assertSame(['fraction', 'depths', 'methods', 'seasons'], array_column($this->read()['mixes'], 'code'));
    }

    public function test_sites_at_one_place_are_combined_for_a_surface(): void
    {
        $place = ['latitude' => 23.8, 'longitude' => 90.5];
        $this->measured($this->site($place), 1);
        $this->measured($this->site($place), 3);
        $this->assertCount(2, $this->read(['site_value' => 'mean'])['sites']);
        $one = $this->read(['site_value' => 'mean'], combine: true)['sites'];
        $this->assertCount(1, $one);
        $this->assertSame(2.0, $one[0]['value']);
        $this->assertCount(2, $one[0]['site_ids']);
    }

    public function test_outliers_are_shown_and_stay(): void
    {
        $this->wells(8, [1, 2, 2, 3, 3, 3, 4, 500]);
        $read = $this->read();
        $this->assertSame([$this->wells[7]->id], $read['outliers']);
        $this->assertCount(8, $read['sites']);
    }
}
