<?php

namespace Tests\Feature\Sampling;

use App\Jobs\GeneratePlanPoints;
use App\Models\ActivityLog;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingPlanRun;
use App\Services\Sampling\PlanGeneration;
use App\Support\Projects\Boundary;
use Illuminate\Support\Facades\Queue;

/** Drafting, generating, approving and versions. Who may do it: PlanAccessTest. */
class PlanTest extends SamplingTestCase
{
    private function places(int $plan): array
    {
        return array_map(fn (array $p) => [$p['label'], $p['latitude'], $p['longitude']], $this->points($plan));
    }

    public function test_the_same_seed_and_settings_give_the_same_points_and_everything_needed_is_saved(): void
    {
        [$a, $b, $c] = [$this->plan()['id'], $this->plan()['id'], $this->plan(['settings' => ['count' => 10, 'seed' => 8]])['id']];
        foreach ([$a, $b, $c] as $id) {
            $this->generate($id)->assertOk()->assertJsonPath('data.points', 10)->assertJsonPath('data.outdated', false)->assertJsonPath('data.generated.algorithm_version', '1.0');
        }
        $first = $this->places($a);
        $this->assertCount(10, $first);
        $this->assertSame($first, $this->places($b));
        $this->assertNotSame($first, $this->places($c));

        $run = SamplingPlanRun::query()->where('sampling_plan_id', $a)->sole();
        $this->assertEqualsCanonicalizing(['method', 'settings', 'area', 'line', 'exclusions', 'strata'], array_keys($run->input)); // MySQL sorts the keys
        $this->assertSame([7, 10], [$run->input['settings']['seed'], $run->input['settings']['count']]);
        $this->assertSame(PlanGeneration::hash($run->input), $run->input_hash);
        // Without a seed one is chosen and saved.
        $id = $this->plan(['settings' => ['count' => 3]])['id'];
        $this->assertIsInt($this->generate($id)->json('data.settings.seed'));
    }

    public function test_points_keep_out_of_exclusion_zones_and_a_change_afterwards_makes_them_outdated(): void
    {
        $id = $this->plan(['method' => 'grid', 'settings' => ['spacing' => 1000, 'seed' => 1]])['id'];
        $zone = ['name' => 'Airport', 'reason' => 'restricted', 'geometry' => self::box(0.3, 0.3, 0.7, 0.7)];
        $this->ask('PUT', "/sampling-plans/{$id}/exclusions", ['version' => 1, 'zones' => [[...$zone, 'reason' => null]]])->assertUnprocessable()->assertJsonValidationErrors(['zones.0.reason']);
        $this->ask('PUT', "/sampling-plans/{$id}/exclusions", ['version' => 1, 'zones' => [$zone]])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.exclusions.0.name', 'Airport');
        $this->ask('PUT', "/sampling-plans/{$id}/exclusions", ['version' => 1, 'zones' => []])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->generate($id)->assertOk();
        $points = $this->points($id);
        $this->assertGreaterThan(80, count($points));
        foreach ($points as $p) {
            $this->assertTrue(Boundary::covers(self::box(), $p['longitude'], $p['latitude']) && ! Boundary::covers($zone['geometry'], $p['longitude'], $p['latitude']));
        }
        $map = $this->ask('GET', "/sampling-plans/{$id}/map")->assertOk()->json('data');
        $this->assertSame('MultiLineString', $map['grid']['type']);
        $this->assertEqualsWithDelta(16, 100 * $map['density']['area']['excluded_km2'] / $map['density']['area']['total_km2'], 0.05);
        $this->assertEqualsWithDelta(1000, $map['density']['nearest']['average_m'], 1);

        $this->ask('POST', "/sampling-plans/{$id}/points/decide", ['action' => 'accept'])->assertOk();
        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'settings' => ['spacing' => 900, 'seed' => 1]])->assertOk()->assertJsonPath('data.outdated', true);
        $this->approve($id)->assertUnprocessable();
        // Decisions are not lost without a yes.
        $this->generate($id)->assertConflict()->assertJsonPath('code', 'confirm_points');
        $this->assertCount(count($points), $this->points($id));
        $this->generate($id, ['points'])->assertOk()->assertJsonPath('data.outdated', false)->assertJsonPath('data.undecided', fn (int $n) => $n > count($points));
    }

    public function test_overlapping_strata_and_uncovered_parts_are_shown_first_and_the_total_is_exact(): void
    {
        $id = $this->plan(['method' => 'stratified', 'settings' => ['count' => 23, 'minimum' => 2, 'share' => 'area', 'seed' => 5]])['id'];
        $this->generate($id)->assertUnprocessable();
        $zones = [['name' => 'Industry', 'geometry' => self::box(0, 0, 0.5, 1)], ['name' => 'Farmland', 'geometry' => self::box(0.4, 0, 0.9, 1)]];
        $this->ask('PUT', "/sampling-plans/{$id}/strata", ['version' => 1, 'zones' => [...$zones, ['name' => 'industry', 'geometry' => self::box()]]])->assertUnprocessable();
        $this->ask('PUT', "/sampling-plans/{$id}/strata", ['version' => 1, 'zones' => $zones])->assertOk();

        $check = $this->ask('POST', "/sampling-plans/{$id}/check")->assertOk()->json('data');
        $this->assertGreaterThan(5, $check['overlap_km2']);
        $this->assertGreaterThan(5, $check['uncovered_km2']);
        $this->assertNotNull($check['overlap']);
        $this->assertSame(23, array_sum(array_column($check['strata'], 'points')));
        $this->generate($id)->assertConflict()->assertJsonPath('code', 'confirm_strata');
        $this->generate($id, ['strata'])->assertOk()->assertJsonPath('data.points', 23);
        $this->assertEquals(array_column($check['strata'], 'points', 'name'), array_count_values(array_column($this->points($id), 'stratum')));
        $this->assertSame(23, array_sum(array_column($this->ask('GET', "/sampling-plans/{$id}/map")->json('data.density.strata'), 'points')));
    }

    public function test_a_file_gives_strata_by_a_property_and_a_broken_one_a_clear_message(): void
    {
        $plan = $this->plan(['method' => 'stratified', 'settings' => ['count' => 5]]);
        $feature = fn (array $geometry, array $properties = []) => ['type' => 'Feature', 'properties' => $properties, 'geometry' => $geometry];
        $file = ['type' => 'FeatureCollection', 'features' => [
            $feature(self::box(0, 0, 0.3, 1), ['use' => "<b>Mill</b>\n"]), $feature(self::box(0.3, 0, 0.6, 1), ['use' => 'Farm']), $feature(self::box(0.6, 0, 1, 1), ['use' => '<b>Mill</b>']),
        ]];
        $send = fn (array $body, string $kind = 'strata') => $this->ask('PUT', "/sampling-plans/{$plan['id']}/{$kind}", ['version' => $this->planVersion($plan['id']), 'zones' => [], ...$body]);
        $send(['file' => $file])->assertUnprocessable()->assertJsonValidationErrors(['field']);
        $this->assertStringContainsString('Shape 1 has no value', $send(['file' => $file, 'field' => 'soil'])->assertUnprocessable()->json('errors.file.0'));
        $strata = $send(['file' => $file, 'field' => 'use'])->assertOk()->json('data.strata');
        $this->assertSame(['<b>Mill</b>', 'Farm'], array_column($strata, 'name'));
        $this->assertSame('MultiPolygon', $strata[0]['geometry']['type']);
        $send(['file' => $file, 'reason' => 'building'], 'exclusions')->assertOk()->assertJsonCount(3, 'data.exclusions');

        $open = self::box();
        array_pop($open['coordinates'][0]);
        $far = self::box();
        $far['coordinates'][0][1][0] = 900;
        foreach ([
            'not closed' => $open, 'outside the Earth' => $far, 'not an area' => ['type' => 'Point', 'coordinates' => [90, 23]], 'not a GeoJSON' => ['hello' => 'world'], 'empty' => ['type' => 'FeatureCollection', 'features' => []],
            'crosses itself' => ['type' => 'Polygon', 'coordinates' => [[[90, 23], [90.1, 23.1], [90.1, 23], [90, 23.2], [90, 23]]]],
            'limit is 5,000' => ['type' => 'Polygon', 'coordinates' => [array_fill(0, 5001, [90.1, 23.1])]],
        ] as $message => $area) {
            $this->assertStringContainsString($message, $this->ask('PUT', "/sampling-plans/{$plan['id']}", ['version' => $this->planVersion($plan['id']), 'area' => $area])->assertUnprocessable()->json('errors.area.0'), $message);
        }
        $this->ask('PUT', "/sampling-plans/{$plan['id']}", ['version' => $this->planVersion($plan['id']), 'method' => 'line', 'line' => self::box()])->assertUnprocessable()->assertJsonValidationErrors(['line']);
        // Neighbours in one file share a border, and holes stay.
        $this->ask('PUT', "/sampling-plans/{$plan['id']}", ['version' => $this->planVersion($plan['id']), 'area' => $file])->assertOk()->assertJsonCount(3, 'data.area.coordinates');
    }

    public function test_impossible_requests_say_why_and_save_no_points(): void
    {
        $id = $this->plan(['settings' => ['count' => 500, 'min_distance' => 5000, 'max_attempts' => 5000, 'seed' => 1]])['id'];
        $this->assertMatchesRegularExpression('/^Only \d+ of 500 points could be placed/', $this->generate($id)->assertUnprocessable()->json('message'));
        $this->assertSame([], $this->points($id));
        $this->ask('GET', "/sampling-plans/{$id}/generate")->assertJsonPath('data.run.status', 'failed');
        foreach ([['count' => 5001], ['count' => 0], ['count' => 'x'], ['count' => 5, 'seed' => -1]] as $settings) {
            $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'settings' => $settings])->assertUnprocessable();
        }
        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'settings' => []])->assertOk();
        $this->generate($id)->assertUnprocessable()->assertJsonValidationErrors(['settings.count']);
        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'target_density' => 2])->assertUnprocessable()->assertJsonValidationErrors(['target_density_source']);
    }

    public function test_a_large_plan_is_made_by_the_queue_and_can_be_stopped(): void
    {
        Queue::fake();
        $id = $this->plan(['settings' => ['count' => 1500, 'seed' => 1]])['id'];
        $this->generate($id)->assertStatus(202)->assertJsonPath('data.run.status', 'queued');
        Queue::assertPushed(GeneratePlanPoints::class, 1);
        $this->generate($id)->assertConflict();
        $this->approve($id)->assertConflict();
        $this->ask('DELETE', "/sampling-plans/{$id}/generate")->assertOk()->assertJsonPath('data.run.status', 'cancelled');
        // The worker comes too late.
        $run = SamplingPlanRun::query()->latest('id')->first();
        (new GeneratePlanPoints($run->id))->handle(app(PlanGeneration::class));
        $this->assertSame([], $this->points($id));

        $this->generate($id)->assertStatus(202);
        // The plan changes while the points are made: they are not saved.
        $run = SamplingPlanRun::query()->latest('id')->first();
        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'settings' => ['count' => 1400, 'seed' => 1]])->assertOk();
        (new GeneratePlanPoints($run->id))->handle(app(PlanGeneration::class));
        $this->assertSame(['failed', 0], [$run->refresh()->status, SamplingPlanPoint::query()->count()]);

        $this->generate($id)->assertStatus(202);
        (new GeneratePlanPoints(SamplingPlanRun::query()->latest('id')->value('id')))->handle(app(PlanGeneration::class));
        $this->ask('GET', "/sampling-plans/{$id}")->assertJsonPath('data.points', 1400)->assertJsonPath('data.run.progress', 100);
        $this->assertSame('P0001', $this->points($id)[0]['label']);
    }

    public function test_an_approved_plan_is_locked_and_a_new_version_keeps_the_old_one(): void
    {
        $draft = $this->plan()['id'];
        $this->approve($draft)->assertUnprocessable();
        $this->generate($draft)->assertOk();
        $this->assertStringContainsString('10 points have no decision', $this->approve($draft)->assertUnprocessable()->json('message'));

        $id = $this->approved();
        $point = $this->points($id)[0];
        foreach ([
            ['PUT', '', ['version' => $this->planVersion($id), 'name' => 'x']], ['PUT', '/strata', ['version' => $this->planVersion($id), 'zones' => []]], ['PUT', '/exclusions', ['version' => $this->planVersion($id), 'zones' => []]],
            ['POST', '/generate', ['version' => $this->planVersion($id), 'confirm' => ['points']]], ['POST', '/points', ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'x']], ['POST', '/points/decide', ['action' => 'reject', 'points' => [$point['id']], 'reason' => 'x']],
            ['PUT', "/points/{$point['id']}", ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'x']], ['PUT', "/points/{$point['id']}", ['is_background' => true]], ['POST', "/points/{$point['id']}/replace", ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'x']],
            ['POST', '/points/suggest', []], ['POST', '/approve', ['version' => $this->planVersion($id)]],
        ] as [$method, $path, $body]) {
            $this->ask($method, "/sampling-plans/{$id}{$path}", $body)->assertConflict()->assertJsonPath('code', 'plan_locked');
        }
        $this->visits($id);
        $before = $this->points($id);

        $this->ask('POST', "/sampling-plans/{$id}/versions", [])->assertUnprocessable();
        $new = $this->ask('POST', "/sampling-plans/{$id}/versions", ['reason' => 'Two points moved'])->assertCreated()->assertJsonPath('data.version_number', 2)->assertJsonPath('data.status', 'draft')->assertJsonPath('data.outdated', false)->assertJsonPath('data.points', 10)->json('data.id');
        $this->ask('POST', "/sampling-plans/{$id}/versions", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'draft_exists')->assertJsonPath('data.id', $new);
        $first = $this->points($new)[0];
        $this->ask('PUT', "/sampling-plans/{$new}/points/{$first['id']}", ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'No access'])->assertOk();
        $this->assertSame($before, $this->points($id));
        $this->ask('GET', "/sampling-plans/{$id}")->assertJsonPath('data.status', 'approved');

        $this->approve($new)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->ask('GET', "/sampling-plans/{$id}")->assertJsonPath('data.status', 'superseded');
        $this->ask('GET', "/sampling-plans/{$id}/versions")->assertJsonPath('data.*.version_number', [2, 1])->assertJsonPath('data.0.version_note', 'Two points moved');
        // Only one version is in force, also after a detour through the archive.
        $this->ask('POST', "/sampling-plans/{$new}/archive")->assertOk();
        $this->ask('POST', "/sampling-plans/{$new}/archive")->assertConflict();
        $this->ask('GET', '/sampling-plans?status=archived')->assertJsonPath('data.*.id', [$new]);
        $this->ask('POST', "/sampling-plans/{$new}/restore")->assertOk()->assertJsonPath('data.status', 'approved');
        $actions = ActivityLog::query()->where('module', 'sampling')->pluck('action')->unique();
        foreach (['plan_created', 'plan_generated', 'plan_points_accept', 'plan_approved', 'plan_visits_added', 'plan_version_created', 'plan_point_moved', 'plan_superseded', 'plan_archived', 'plan_restored'] as $action) {
            $this->assertContains($action, $actions);
        }
        $this->ask('GET', "/sampling-plans/{$new}/history")->assertOk()->assertJsonPath('data.0.action', 'plan_restored');
    }

    public function test_the_study_area_is_copied_and_another_method_removes_the_points_only_after_a_yes(): void
    {
        $this->actAs($this->manager);
        $this->project->studyArea()->update(['boundary' => null]);
        $this->ask('POST', "{$this->path}/sampling-plans", ['name' => 'x', 'sample_environment' => 'soil', 'method' => 'random', 'area_source' => 'study_area'])->assertUnprocessable()->assertJsonValidationErrors(['area_source']);
        $this->project->studyArea()->update(['boundary' => json_encode(self::box(0, 0, 0.5, 0.5))]);
        $id = $this->plan(['area_source' => 'study_area', 'area' => null])['id'];
        $this->project->studyArea()->update(['boundary' => json_encode(self::box())]);
        $this->assertEquals(self::box(0, 0, 0.5, 0.5), SamplingPlan::query()->find($id)->area);
        $this->generate($id)->assertOk();

        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'method' => 'grid', 'settings' => ['spacing' => 500]])->assertConflict()->assertJsonPath('code', 'points_removed');
        $this->ask('PUT', "/sampling-plans/{$id}", ['version' => $this->planVersion($id), 'method' => 'grid', 'settings' => ['spacing' => 500], 'remove_points' => true])->assertOk()->assertJsonPath('data.points', 0)->assertJsonPath('data.settings', ['spacing' => 500]);
        $preview = $this->ask('POST', "/sampling-plans/{$id}/check", ['settings' => ['by' => 'count', 'count' => 50]])->assertOk()->json('data.preview');
        $this->assertEqualsWithDelta(50, $preview['points'], 5);
        $this->assertEqualsWithDelta(750, $preview['spacing'], 100);
    }

    public function test_points_along_a_line_and_the_sample_size_helper(): void
    {
        $line = ['type' => 'LineString', 'coordinates' => [[90.3, 23.7], [90.3, 23.8]]];
        $id = $this->plan(['method' => 'line', 'area_source' => null, 'area' => null, 'line' => $line, 'settings' => ['by' => 'spacing', 'spacing' => 1000]])['id'];
        $this->generate($id)->assertOk()->assertJsonPath('data.points', 12);
        $density = $this->ask('GET', "/sampling-plans/{$id}/map")->json('data.density');
        $this->assertEqualsWithDelta(11.075, $density['line_km'], 0.005);
        $this->assertEqualsWithDelta(12 / 11.075, $density['per_km'], 0.001);
        $this->assertEqualsWithDelta(1000, $density['nearest']['max_m'], 1);
        $this->assertNull($density['per_km2']);

        $this->ask('GET', '/sampling-plans/sample-size?deviation=12&margin=3&confidence=95')->assertOk()->assertJsonPath('data.points', 62)->assertJsonPath('data.formula', fn ($f) => str_contains($f, 'n ='));
        $this->ask('GET', '/sampling-plans/sample-size?deviation=12&margin=0&confidence=94')->assertUnprocessable()->assertJsonValidationErrors(['margin', 'confidence']);
    }
}
