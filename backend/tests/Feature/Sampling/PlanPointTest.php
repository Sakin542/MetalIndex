<?php

namespace Tests\Feature\Sampling;

use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;

/** Decisions about suggested points, and the sites made from them. */
class PlanPointTest extends SamplingTestCase
{
    private function send(int $plan, string $path, array $body, string $method = 'POST')
    {
        return $this->ask($method, "/sampling-plans/{$plan}/points{$path}", $body);
    }

    public function test_every_point_is_a_suggestion_until_somebody_decides(): void
    {
        $id = $this->plan()['id'];
        $this->generate($id)->assertOk();
        $points = $this->points($id);
        $this->assertSame(['suggested'], array_values(array_unique(array_column($points, 'status'))));
        $this->assertNotSame('', $points[0]['reason']);
        $this->send($id, '/decide', ['action' => 'reject', 'points' => [$points[0]['id']]])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->send($id, '/decide', ['action' => 'reject', 'points' => [$points[0]['id']], 'reason' => 'No access'])->assertOk()->assertJsonPath('data.changed', 1);
        $this->send($id, '/decide', ['action' => 'accept', 'points' => [$points[1]['id'], $points[2]['id']]])->assertOk()->assertJsonPath('data.changed', 2);
        $this->send($id, '/decide', ['action' => 'accept', 'points' => [$points[1]['id'], 999999]])->assertUnprocessable();
        // The rest: what was rejected stays rejected.
        $this->send($id, '/decide', ['action' => 'accept'])->assertOk()->assertJsonPath('data.changed', 7);
        $this->ask('GET', "/sampling-plans/{$id}/points")->assertJsonPath('meta.counts', ['accepted' => 9, 'rejected' => 1])->assertJsonPath('data.0.decision_reason', 'No access');
        $this->ask('GET', "/sampling-plans/{$id}")->assertJsonPath('data.points', 9);
        $this->send($id, '/decide', ['action' => 'reset', 'points' => [$points[0]['id']]])->assertOk();
        $this->assertSame(['suggested', null], [$this->points($id)[0]['status'], $this->points($id)[0]['decision_reason']]);
    }

    public function test_a_moved_point_is_checked_again_and_keeps_where_it_was(): void
    {
        $id = $this->plan(['method' => 'stratified', 'settings' => ['count' => 10, 'seed' => 3]])['id'];
        $this->ask('PUT', "/sampling-plans/{$id}/strata", ['version' => 1, 'zones' => [['name' => 'West', 'geometry' => self::box(0, 0, 0.5, 1)], ['name' => 'East', 'geometry' => self::box(0.5, 0, 1, 1)]]])->assertOk();
        $this->ask('PUT', "/sampling-plans/{$id}/exclusions", ['version' => 2, 'zones' => [['name' => 'Factory', 'reason' => 'no_permission', 'geometry' => self::box(0.8, 0.8, 0.9, 0.9)]]])->assertOk();
        $this->generate($id)->assertOk();
        $point = $this->points($id)[0];
        $this->assertSame('West', $point['stratum']);
        $move = fn (array $body) => $this->send($id, "/{$point['id']}", $body, 'PUT');
        $move(['latitude' => 23.75, 'longitude' => 90.31])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $codes = fn (float $lat, float $lng) => array_column($move(['latitude' => $lat, 'longitude' => $lng, 'reason' => 'No access'])->assertOk()->json('data.warnings'), 'code');
        $this->assertSame([], $codes(23.75, 90.31));
        $this->assertSame(['outside_area', 'other_stratum'], $codes(24.5, 90.31));
        $this->assertSame(['excluded', 'other_stratum'], $codes(23.785, 90.385));

        $moved = $this->points($id)[0];
        $this->assertSame(['accepted', 'East', 'No access', 23.785], [$moved['status'], $moved['stratum'], $moved['decision_reason'], $moved['latitude']]);
        $this->assertSame(['latitude' => $point['latitude'], 'longitude' => $point['longitude']], $moved['original']);
        $this->assertCount(2, $moved['warnings']);
        // Degrees, minutes and seconds work too.
        $move(['latitude' => "23°45'0\"N", 'longitude' => "90 21 0 E", 'reason' => 'x'])->assertOk()->assertJsonPath('data.latitude', 23.75);
        $this->send($id, '/decide', ['action' => 'reset', 'points' => [$point['id']]])->assertOk();
        $this->assertSame([$point['latitude'], 'West', null], [$this->points($id)[0]['latitude'], $this->points($id)[0]['stratum'], $this->points($id)[0]['original']]);
    }

    public function test_points_can_be_replaced_added_by_hand_and_suggested_in_gaps(): void
    {
        $id = $this->plan(['settings' => ['count' => 2, 'seed' => 3]])['id'];
        $this->generate($id)->assertOk();
        $old = $this->points($id)[0];
        $new = $this->send($id, "/{$old['id']}/replace", ['latitude' => 23.71, 'longitude' => 90.31, 'reason' => 'Flooded'])->assertCreated()->assertJsonPath('data.replaces', $old['label'])->assertJsonPath('data.label', 'P003')->json('data');
        $this->assertStringContainsString('Flooded', $new['reason']);
        $this->send($id, "/{$old['id']}/replace", ['latitude' => 23.71, 'longitude' => 90.31, 'reason' => 'x'])->assertConflict();
        $this->send($id, '/decide', ['action' => 'accept', 'points' => [$old['id']]])->assertConflict();
        $this->send($id, '', ['latitude' => 23.79, 'longitude' => 90.31])->assertUnprocessable();
        $this->send($id, '', ['latitude' => 23.79, 'longitude' => 90.31, 'reason' => 'Upstream of the mill', 'is_background' => true])->assertCreated()->assertJsonPath('data.is_background', true)->assertJsonPath('data.origin', 'manual');

        $gap = $this->ask('GET', "/sampling-plans/{$id}/map")->json('data.density.gaps.0');
        $this->send($id, '/suggest', ['count' => 2])->assertCreated()->assertJsonPath('data.added', 2);
        $points = $this->points($id);
        $this->assertCount(6, $points);
        $this->assertSame(['gap', 'suggested', $gap['latitude']], [$points[4]['origin'], $points[4]['status'], $points[4]['latitude']]);
        $this->assertMatchesRegularExpression('/farthest from any other point: [\d.]+ km/', $points[4]['reason']);

        // A manual plan has nothing to generate, and is approved like the others.
        $manual = $this->plan(['method' => 'manual', 'area_source' => null, 'area' => null, 'settings' => []])['id'];
        $this->generate($manual)->assertUnprocessable();
        foreach ([90.31, 90.32] as $lng) {
            $this->send($manual, '', ['latitude' => 23.7, 'longitude' => $lng, 'reason' => 'Bridge'])->assertCreated();
        }
        $this->assertEqualsWithDelta(1020, $this->ask('GET', "/sampling-plans/{$manual}/map")->json('data.density.nearest.average_m'), 2);
        $this->approve($manual)->assertOk();
    }

    public function test_accepted_points_become_planned_sites_once(): void
    {
        $id = $this->plan()['id'];
        $this->generate($id)->assertOk();
        $points = $this->points($id);
        $near = $this->site(['site_code' => 'NEAR', 'latitude' => $points[0]['latitude'] + 0.0003, 'longitude' => $points[0]['longitude']]);
        $this->assertEqualsWithDelta(33, $this->points($id)[0]['near_site']['distance_m'], 1);
        $this->send($id, "/{$points[1]['id']}", ['sampling_site_id' => $near->id], 'PUT')->assertUnprocessable();
        $this->send($id, "/{$points[0]['id']}", ['sampling_site_id' => $near->id], 'PUT')->assertOk()->assertJsonPath('data.site.site_code', 'NEAR')->assertJsonPath('data.latitude', (float) $near->refresh()->latitude);
        $this->send($id, '/decide', ['action' => 'reject', 'points' => [$points[1]['id']], 'reason' => 'x'])->assertOk();
        $this->send($id, "/{$points[2]['id']}", ['is_background' => true], 'PUT')->assertOk();
        $this->send($id, '/decide', ['action' => 'accept'])->assertOk();

        $create = fn (array $body = ['site_type' => 'agricultural_field']) => $this->ask('POST', "/sampling-plans/{$id}/create-sites", $body);
        $create()->assertConflict();
        $this->assertSame(1, SamplingSite::query()->count());
        $this->approve($id)->assertOk();
        $create(['site_type' => 'other'])->assertUnprocessable();
        $create()->assertOk()->assertJsonPath('data', ['created' => 8, 'left' => 0]);
        $create()->assertOk()->assertJsonPath('data', ['created' => 0, 'left' => 0]);
        $this->assertSame(9, SamplingSite::query()->count());

        $site = SamplingSite::query()->where('site_name', 'Baseline P003')->sole();
        $this->assertSame(['planned', 'background', 'soil', number_format($points[2]['latitude'], 7, '.', '')], [$site->site_status->value, $site->purpose->value, $site->sampling_environment->value, $site->latitude]);
        $this->ask('GET', "/sites/{$site->id}")->assertJsonPath('data.plan', ['id' => $id, 'name' => 'Baseline', 'version_number' => 1, 'label' => 'P003']);
        $this->assertNull($this->ask('GET', '/sites/'.$this->site()->id)->json('data.plan'));

        // The next version knows the sites; only a moved point needs a new one.
        $new = $this->ask('POST', "/sampling-plans/{$id}/versions", ['reason' => 'x'])->json('data.id');
        $third = $this->points($new)[2];
        $this->assertSame($site->id, $third['site']['id']);
        $this->send($new, "/{$third['id']}", ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'x'], 'PUT')->assertOk()->assertJsonPath('data.site', null);
        $this->approve($new)->assertOk();
        $this->ask('POST', "/sampling-plans/{$new}/create-sites", ['site_type' => 'agricultural_field'])->assertJsonPath('data.created', 1);
        // A site can still be deleted; its points let go of it.
        $this->ask('DELETE', "/sites/{$site->id}", ['code' => $site->site_code])->assertOk();
        $this->assertNull(SamplingPlanPoint::query()->find($points[2]['id'])->sampling_site_id);
    }
}
