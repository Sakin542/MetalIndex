<?php

namespace Tests\Feature\Spatial;

use App\Jobs\CalculateSpatialAnalysis;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Models\AnalyticalMethod;
use App\Models\IndexResult;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Services\Spatial\SpatialRuns;
use App\Services\Spatial\Worker;
use Illuminate\Support\Facades\Queue;

/** What people do with analyses, with the real worker. */
class SpatialAnalysisTest extends SpatialTestCase
{
    public function test_an_analysis_is_calculated_and_explains_itself(): void
    {
        $this->wells(12);
        $analysis = $this->analysis('distribution', ['classes' => 'equal', 'class_count' => 4]);

        $this->ask('GET', "/spatial-analyses/{$analysis->id}")->assertOk()->assertJsonPath('data.state', 'live')->assertJsonPath('data.sites_count', 12)->assertJsonPath('data.result_version', 1)->assertJsonPath('data.can.update', true);
        $made = $this->answer($analysis);
        $this->assertSame([12, 1, 12, 6.5], [$made['result']['summary']['count'], $made['result']['summary']['min'], $made['result']['summary']['max'], $made['result']['summary']['mean']]);
        $this->assertSame('mg/L', $made['data']['unit']);
        $this->assertCount(12, $made['inputs']);
        $this->assertSame(7, $made['seed']);
        $this->assertSame('Created', $made['reason']);
        $this->assertNotEmpty($made['software']['numpy']);
        $this->assertSame(['spatial_created'], ActivityLog::query()->where('module', 'spatial')->pluck('action')->all());
    }

    public function test_a_long_calculation_answers_202_with_the_address_of_its_status(): void
    {
        $this->wells(5);
        Queue::fake([CalculateSpatialAnalysis::class]);
        $answer = $this->actingAs($this->researcher)->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'Arsenic', 'kind' => 'hotspots', 'filters' => self::filters(), 'settings' => ['weights' => ['type' => 'distance', 'distance' => 800]]]);
        $answer->assertStatus(202)->assertJsonPath('data.state', 'updating');
        $this->getJson($answer->json('data.status_url'), ['X-Organization-Id' => $this->org->id])->assertOk()->assertJsonPath('data.status', 'queued');
        Queue::assertPushedOn('spatial', CalculateSpatialAnalysis::class);
        $this->ask('GET', "/spatial-analyses/{$answer->json('data.id')}/result")->assertNotFound();
        $this->ask('POST', "/spatial-analyses/{$answer->json('data.id')}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->ask('POST', "/spatial-analyses/{$answer->json('data.id')}/cancel")->assertConflict();
    }

    public function test_results_that_should_not_be_mixed_need_agreement(): void
    {
        $this->wells(3);
        $this->actingAs($this->manager);
        $send = fn (array $accepted) => $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'distribution', 'filters' => self::filters(['accepted' => $accepted]), 'settings' => []]);
        $send([])->assertConflict()->assertJsonPath('code', 'needs_agreement');
        $send(['fraction'])->assertConflict();
        $send(['fraction', 'methods'])->assertStatus(200);
    }

    public function test_the_check_shows_numbers_and_suggests_settings(): void
    {
        $this->wells(12);
        $check = $this->actingAs($this->manager)->ask('POST', "{$this->path}/spatial-analyses/check", ['kind' => 'hotspots', 'filters' => self::filters()])->assertOk()->json('data');
        $this->assertSame([12, 12], [$check['counts']['sites'], $check['counts']['results']]);
        $this->assertTrue($check['enough'] && $check['few']);
        $this->assertEqualsWithDelta(510, $check['suggested']['distance'], 15);
        $this->ask('GET', "{$this->path}/spatial-options?environment=groundwater&metal_id=".self::metal())->assertOk()->assertJsonPath('data.metals.0.approved', 12)->assertJsonPath('data.environments.0.surface', true);
    }

    public function test_another_environment_can_still_be_chosen_after_the_first(): void
    {
        [$water, $earth] = AnalyticalMethod::factory()->count(2)->create()->modelKeys();
        $this->measured($this->site(), 1, [], ['analytical_method_id' => $water]);
        $soil = $this->sample(['sample_type' => 'soil', 'collection_date' => '2026-03-05']);
        $this->results($soil, ['Pb' => 5], 'mg/kg', ['analytical_method_id' => $earth]);
        $index = IndexResult::factory()->create(['analysis_id' => Analysis::factory()->create(['project_id' => $this->project->id])->id, 'sample_id' => $soil->id, 'calculation_status' => 'completed'])->pollution_index_id;
        $this->results($this->sample(['sample_type' => 'sediment']), ['Cd' => 2], 'mg/kg', ['validation_status' => 'pending']);
        $elsewhere = Project::factory()->create(['organization_id' => $this->org->id]);
        $this->results($this->sample(['project_id' => $elsewhere->id, 'sampling_site_id' => $this->site(['project_id' => $elsewhere->id])->id]), ['As' => 3]);

        $options = fn (string $query = '') => $this->ask('GET', "{$this->path}/spatial-options{$query}")->assertOk()->json('data');
        $about = fn (array $data) => [array_column($data['metals'], 'symbol'), array_column($data['indices'], 'id'), array_column($data['methods'], 'id'), $data['dates']];
        foreach ([[$this->viewer, ['groundwater', 'soil']], [$this->manager, ['groundwater', 'sediment', 'soil']]] as [$person, $environments]) {
            $this->actingAs($person);
            foreach (['', '?environment=groundwater', '?environment=soil'] as $query) {
                $this->assertEqualsCanonicalizing($environments, array_column($options($query)['environments'], 'value'), $person->name.$query);
            }
            $this->assertSame([['As'], [], [$water], ['2026-01-10', '2026-01-10']], $about($options('?environment=groundwater')));
            $this->assertSame([['Pb'], [$index], [$earth], ['2026-03-05', '2026-03-05']], $about($options('?environment=soil')));
        }
    }

    public function test_nothing_is_calculated_without_data_and_errors_are_clear(): void
    {
        $this->actingAs($this->manager);
        $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'distribution', 'filters' => self::filters(), 'settings' => []])->assertStatus(422)->assertJsonPath('message', 'There are no results for this choice.');
        $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'magic', 'filters' => ['environment' => 'air'], 'settings' => []])->assertStatus(422)->assertJsonValidationErrors(['kind', 'filters.environment', 'filters.metal_id']);

        $this->wells(12, array_fill(0, 12, 3));
        $few = $this->analysis('hotspots', ['weights' => ['type' => 'distance', 'distance' => 800]]);
        $this->assertSame(['failed', 'All sites have the same value, so a hotspot analysis cannot be calculated.'], [$few->status, $few->message]);
        $this->assertSame(1, ActivityLog::query()->where('action', 'spatial_failed')->count());
    }

    public function test_a_failed_run_keeps_the_last_good_result(): void
    {
        $this->wells(12);
        $analysis = $this->analysis('hotspots', ['weights' => ['type' => 'distance', 'distance' => 800]]);
        $this->ask('PUT', "/spatial-analyses/{$analysis->id}", ['version' => 1, 'settings' => ['weights' => ['type' => 'distance', 'distance' => 5]]])->assertOk()->assertJsonPath('data.state', 'failed')->assertJsonPath('data.result_version', 1);
        $this->assertSame(1, $this->answer($analysis)['number']);
    }

    public function test_settings_are_changed_with_a_reason_and_an_old_form_is_refused(): void
    {
        $this->wells(12);
        $analysis = $this->analysis();
        $this->ask('PUT', "/spatial-analyses/{$analysis->id}", ['version' => 1, 'name' => 'Only the name'])->assertOk()->assertJsonPath('data.result_version', 1);
        $this->ask('PUT', "/spatial-analyses/{$analysis->id}", ['version' => 1, 'name' => 'Old form'])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->ask('PUT', "/spatial-analyses/{$analysis->id}", ['version' => 2, 'settings' => ['class_count' => 3], 'filters' => self::filters(['excluded' => [['site_id' => $this->wells[0]->id, 'reason' => 'Pump was broken']]])])->assertOk();
        $new = $this->answer($analysis);
        $this->assertSame([2, 'Settings changed', 11], [$new['number'], $new['reason'], $new['sites_count']]);
        $this->assertSame('Pump was broken', ActivityLog::query()->firstWhere('action', 'spatial_points_excluded')->new_values['excluded'][0]['reason']);

        $compare = $this->ask('GET', "/spatial-analyses/{$analysis->id}/versions/2/compare")->assertOk()->json('data');
        $this->assertSame([$this->wells[0]->id], array_column($compare['sites_removed'], 'id'));
        $this->assertContains('class_count', array_column($compare['settings'], 'key'));
        $this->assertSame([12, 11], [$compare['summary']['old']['sites'], $compare['summary']['new']['sites']]);
        $this->ask('GET', "/spatial-analyses/{$analysis->id}/versions")->assertOk()->assertJsonPath('data.0.number', 2)->assertJsonPath('meta.total', 2);
    }

    public function test_the_same_data_settings_and_seed_give_the_same_result(): void
    {
        $this->wells(15, [1, 2, 9, 4, 5, 6, 30, 28, 9, 10, 11, 31, 29, 14, 1]);
        $analysis = $this->analysis('hotspots', ['weights' => ['type' => 'distance', 'distance' => 800]]);
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertSuccessful()->assertJsonPath('data.result_version', 2);
        $this->assertSame($this->answer($analysis, 1)['result'], $this->answer($analysis, 2)['result']);
    }

    public function test_a_snapshot_never_changes(): void
    {
        $this->wells(12);
        $analysis = $this->analysis();
        $id = $this->ask('POST', "/spatial-analyses/{$analysis->id}/snapshot", ['name' => 'For the paper'])->assertCreated()->assertJsonPath('data.state', 'snapshot')->assertJsonPath('data.source.id', $analysis->id)->json('data.id');
        $before = $this->answer($copy = SpatialAnalysis::query()->findOrFail($id));

        $this->measured($this->wells[0], 99, ['collection_date' => '2026-02-01']);
        $this->assertSame(2, $this->answer($analysis)['number']);
        $this->assertSame($before, $this->answer($copy));
        foreach ([['PUT', '', ['version' => 1, 'name' => 'X']], ['POST', '/run', []], ['POST', '/snapshot', ['name' => 'X']]] as [$method, $path, $data]) {
            $this->ask($method, "/spatial-analyses/{$id}{$path}", $data)->assertConflict();
        }
        $this->assertThrows(fn () => $copy->currentVersion->delete());
        $this->assertThrows(fn () => $copy->currentVersion->update(['result' => []]));
    }

    public function test_old_versions_are_removed_but_never_an_exported_one(): void
    {
        config(['spatial.versions_kept' => 2]);
        $this->wells(5);
        $analysis = $this->analysis();
        $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=csv")->assertOk();
        foreach (range(1, 4) as $i) {
            $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertSuccessful();
        }
        $this->assertSame([1, 4, 5], $analysis->versions()->orderBy('number')->pluck('number')->all());
    }

    public function test_surface_contours_and_zones_of_groundwater(): void
    {
        $this->wells(25, array_map(fn (int $i) => 1 + $i % 5 + intdiv($i, 5), range(0, 24)));
        $surface = $this->answer($this->analysis('interpolation', ['cell' => 100]));
        $this->assertSame('idw', $surface['result']['method']);
        $this->assertArrayHasKey('rmse', $surface['result']['validation']['kriging']);
        $this->assertCount($surface['result']['grid']['nx'] * $surface['result']['grid']['ny'], $surface['result']['grid']['values']);

        $limit = ['from' => 'custom', 'values' => [4, 6], 'reason' => 'Test classes', 'source' => 'Test'];
        $zones = $this->answer($this->analysis('zones', ['cell' => 100, 'limit' => $limit]))['result'];
        $this->assertCount(3, $zones['zones']);
        $this->assertEqualsWithDelta($zones['covered_km2'], array_sum(array_column($zones['zones'], 'km2')), 1e-6);
        $this->assertSame([4, 6], $this->answer($this->analysis('contours', ['cell' => 100, 'limit' => $limit, 'contours' => ['levels' => 'limits']]))['result']['contours']['levels']);
    }

    public function test_nothing_is_estimated_between_places_in_a_river(): void
    {
        $this->wells(12, sample: ['sample_type' => 'surface_water']);
        $this->actingAs($this->manager);
        $send = fn (string $kind, array $settings) => $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => $kind, 'filters' => self::filters(['environment' => 'surface_water']), 'settings' => $settings]);
        $send('interpolation', [])->assertStatus(422)->assertJsonPath('message', 'Values between the sites cannot be estimated here.');
        $limit = ['from' => 'custom', 'values' => [4], 'reason' => 'Test', 'source' => 'Test'];
        $made = $send('zones', ['surface' => false, 'limit' => $limit])->assertSuccessful()->json('data.id');
        $this->assertSame([0, 0, 0, 0, 1], array_slice($this->ask('GET', "/spatial-analyses/{$made}/result")->json('data.result.classes'), 0, 5));
    }

    public function test_limits_come_from_the_standards_only(): void
    {
        $this->wells(12);
        $options = fn (string $environment) => $this->actingAs($this->manager)->ask('GET', "{$this->path}/spatial-options?environment={$environment}&metal_id=".self::metal())->json('data.limits');
        $this->assertNotEmpty($surface = $options('surface_water'));
        $wrong = array_values(array_diff(array_column($surface, 'id'), array_column($options('groundwater'), 'id')));
        if ($wrong !== []) {
            $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'distribution', 'filters' => self::filters(), 'settings' => ['classes' => 'limits', 'limit' => ['from' => 'standard', 'ids' => [$wrong[0]]]]])->assertStatus(422)->assertJsonPath('message', 'No limit of the chosen standard fits this metal and environment.');
        }
        $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'zones', 'filters' => self::filters(), 'settings' => []])->assertStatus(422);
        $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'A', 'kind' => 'zones', 'filters' => self::filters(), 'settings' => ['limit' => ['from' => 'custom', 'values' => [3]]]])->assertStatus(422)->assertJsonValidationErrors(['settings.limit.reason', 'settings.limit.source']);
    }

    public function test_an_older_run_cannot_save_over_a_newer_one(): void
    {
        $this->wells(5);
        $analysis = $this->analysis();
        // The run is cancelled and started again while the first one still calculates.
        $calls = new \ArrayObject;
        $this->app->bind(Worker::class, fn () => new class($analysis, $calls) extends Worker
        {
            public function __construct(private readonly SpatialAnalysis $analysis, private readonly \ArrayObject $calls) {}

            public function run(array $job, ?\Closure $progress = null, string $folder = 'spatial'): array
            {
                $this->calls->append(1);
                if (count($this->calls) === 1) {
                    SpatialAnalysis::query()->whereKey($this->analysis->id)->update(['status' => 'queued', 'run_token' => null]);
                    app(SpatialRuns::class)->execute($this->analysis->id);
                }

                return ['result' => ['run' => count($this->calls)], 'software' => []];
            }
        });
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertSuccessful();
        $this->assertCount(2, $calls);
        $this->assertSame([1, 2], $analysis->versions()->orderBy('number')->pluck('number')->all());
        $this->assertSame('ready', $analysis->refresh()->status);
    }

    public function test_a_change_during_a_run_starts_exactly_one_more(): void
    {
        $this->wells(5);
        $analysis = $this->analysis();
        $calls = new \ArrayObject;
        $change = fn () => $this->wells[0]->update(['latitude' => 23.76]);
        $this->app->bind(Worker::class, fn () => new class($change, $calls) extends Worker
        {
            public function __construct(private readonly \Closure $change, private readonly \ArrayObject $calls) {}

            public function run(array $job, ?\Closure $progress = null, string $folder = 'spatial'): array
            {
                $this->calls->append(1);
                count($this->calls) === 1 && ($this->change)();

                return ['result' => ['run' => count($this->calls)], 'software' => []];
            }
        });
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertSuccessful();
        $this->assertCount(2, $calls);
        $this->assertSame(['Created', 'Calculated again', 'A site was moved'], $analysis->versions()->orderBy('number')->pluck('reason')->all());
        $this->assertFalse($analysis->refresh()->is_outdated);
    }

    public function test_lost_calculations_start_again(): void
    {
        $this->wells(5);
        $analysis = $this->analysis();
        SpatialAnalysis::query()->whereKey($analysis->id)->update(['status' => 'running', 'run_token' => str_repeat('a', 36), 'started_at' => now()->subMinutes(10)]);
        $this->artisan('metalindex:spatial-recover')->assertSuccessful();
        $this->assertSame(['ready', 2], [$analysis->refresh()->status, $analysis->currentVersion->number]);
    }

    public function test_the_number_of_open_calculations_is_limited(): void
    {
        $this->wells(5);
        $analysis = $this->analysis();
        config(['spatial.limits.open_jobs' => 0]);
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertStatus(429);
        config(['spatial.limits.points' => 4]);
        $this->ask('POST', "{$this->path}/spatial-analyses/check", ['kind' => 'distribution', 'filters' => self::filters()])->assertStatus(422);
    }

    public function test_exports(): void
    {
        $this->site(); // not in the analysis
        $this->wells(12);
        $this->wells[0]->update(['site_name' => '=1+1', 'longitude' => -90.4]);
        $this->measured($this->wells[0], 1);
        $analysis = $this->analysis('distribution', ['class_count' => 3]);
        $csv = $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=csv")->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString(',-90.4,', $csv);
        $this->assertSame(13, substr_count(trim($csv), "\n") + 1);
        $geo = json_decode($this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=geojson")->assertOk()->streamedContent(), true);
        $this->assertCount(12, $geo['features']);
        $this->assertStringContainsString('12 sites', $geo['metadata']['method']);
        $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=geotiff")->assertStatus(422);
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/export", ['format' => 'pdf'])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(['csv', 'geojson', 'pdf'], ActivityLog::query()->where('action', 'spatial_exported')->get()->map(fn ($l) => $l->new_values['format'])->all());
    }

    public function test_a_surface_as_geotiff_and_the_method_text(): void
    {
        $this->wells(25);
        $analysis = $this->analysis('interpolation', ['cell' => 200, 'method' => 'kriging', 'kriging' => ['auto' => false, 'nugget' => 1, 'sill' => 50, 'range' => 2000]]);
        $this->assertSame('ready', $analysis->status, (string) $analysis->message);
        $file = $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=geotiff")->assertOk()->baseResponse->getFile();
        $this->assertContains(substr(file_get_contents($file->getPathname()), 0, 4), ["II*\0", "MM\0*"]);
        unlink($file->getPathname());
        $text = $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=text")->assertOk()->streamedContent();
        foreach (['Ordinary kriging', 'nugget 1, sill 50, range 2000 m', 'root mean square error', 'random seed 7'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    public function test_every_kind_has_a_method_text_and_files(): void
    {
        $this->wells(12);
        foreach (['heatmap' => [], 'hotspots' => ['weights' => ['type' => 'neighbours', 'neighbours' => 4]], 'buffers' => ['around' => 'sites', 'site_ids' => [$this->wells[0]->id], 'rings' => [600, 1200], 'land_use' => false]] as $kind => $settings) {
            $analysis = $this->analysis($kind, $settings);
            $this->assertSame('ready', $analysis->status, (string) $analysis->message);
            $this->assertStringContainsString('12 sites', $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=text")->assertOk()->streamedContent());
            $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=csv")->assertOk()->streamedContent();
        }
        $this->assertStringContainsString('ring', $this->ask('GET', "/spatial-analyses/{$analysis->id}/export?format=areas")->assertOk()->streamedContent());
    }
}
