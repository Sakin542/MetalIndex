<?php

namespace Tests\Feature\Samples;

use App\Models\Sample;
use App\Models\SamplingPlanPoint;

/** The planned samples of a visit. */
class VisitSamplesTest extends SampleTestCase
{
    /** @return array{int, list<int>} visit and points with a site */
    private function visit(array $plan = [], int $sites = 3): array
    {
        $id = $this->approved($plan);
        $points = SamplingPlanPoint::query()->where('sampling_plan_id', $id)->orderBy('id')->limit($sites)->get();
        $points->each(fn (SamplingPlanPoint $p) => $p->update(['sampling_site_id' => $this->site()->id]));

        return [$this->visits($id)[0]['id'], $points->modelKeys()];
    }

    public function test_one_click_prepares_a_sample_for_each_site_and_a_second_adds_nothing(): void
    {
        [$visit] = $this->visit();
        $first = $this->ask('POST', "/visits/{$visit}/samples")->assertOk()->json('data');
        $this->assertSame([3, 0, 7], [$first['created'], $first['existing'], count($first['without_site'])]);
        $sample = Sample::query()->firstOrFail();
        $this->assertSame(['planned', 'soil', '2026-06-10', null, null], [$sample->status->value, $sample->sample_type->value, $sample->planned_date->toDateString(), $sample->collection_date, $sample->sample_depth]);
        $this->assertSame([0, 3], array_values(array_intersect_key($this->ask('POST', "/visits/{$visit}/samples")->json('data'), ['created' => 0, 'existing' => 0])));
        $this->assertSame(3, Sample::query()->count());
        $this->ask('GET', "/visits/{$visit}/samples")->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function test_for_water_the_type_is_chosen(): void
    {
        [$visit] = $this->visit(['sample_environment' => 'water']);
        $this->assertCount(3, $this->ask('POST', "/visits/{$visit}/samples")->assertOk()->assertJsonPath('data.created', 0)->json('data.needs_type'));
        $this->ask('POST', "/visits/{$visit}/samples", ['sample_type' => 'groundwater'])->assertOk()->assertJsonPath('data.created', 3);
        $this->assertSame(['groundwater'], Sample::query()->get()->map(fn ($s) => $s->sample_type->value)->unique()->values()->all());
    }

    public function test_a_deleted_plan_can_be_prepared_again_with_a_new_id(): void
    {
        [$visit] = $this->visit(sites: 1);
        $this->ask('POST', "/visits/{$visit}/samples")->assertOk();
        $old = Sample::query()->firstOrFail();
        $this->ask('DELETE', "/samples/{$old->id}")->assertOk();
        $this->ask('POST', "/visits/{$visit}/samples")->assertJsonPath('data.created', 1);
        $this->assertNotSame($old->sample_code, Sample::query()->firstOrFail()->sample_code);
    }

    public function test_who_may_prepare(): void
    {
        [$visit] = $this->visit();
        $this->by($this->viewer)->ask('POST', "/visits/{$visit}/samples")->assertForbidden();
        $this->by($this->newcomer())->ask('POST', "/visits/{$visit}/samples")->assertNotFound();
    }
}
