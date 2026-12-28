<?php

namespace Tests\Feature\Spatial;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Events\SpatialAnalysisChanged;
use App\Jobs\CalculateSpatialAnalysis;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Models\StandardLimit;
use App\Models\User;
use App\Services\Spatial\LiveChannels;
use App\Services\Spatial\SpatialRuns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/** A saved change reaches the analyses it concerns, once, and the people who may see them. */
class LiveUpdatesTest extends SpatialTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->wells(5);
    }

    private function versions(SpatialAnalysis $analysis): int
    {
        return $analysis->versions()->count();
    }

    public function test_an_approval_through_the_api_updates_the_result(): void
    {
        $analysis = $this->analysis();
        $sample = $this->measured($this->wells[0], 70, ['collection_date' => '2026-02-01'], ['validation_status' => 'pending']);
        $this->assertSame(1, $this->versions($analysis));
        $result = $sample->measurements()->firstOrFail();
        $this->actingAs($this->manager)->ask('POST', "/measurements/{$result->id}/review", ['decision' => 'approved'])->assertSuccessful();

        $new = $this->answer($analysis);
        $this->assertSame([2, 'Results changed', 70], [$new['number'], $new['reason'], $new['result']['summary']['max']]);
        $compare = $this->ask('GET', "/spatial-analyses/{$analysis->id}/versions/2/compare")->json('data');
        $this->assertSame([[$this->wells[0]->id, [$result->id]]], array_map(fn (array $s) => [$s['id'], $s['results_added']], $compare['sites_changed']));
    }

    public function test_only_the_analyses_that_use_a_result_are_calculated_again(): void
    {
        $same = $this->analysis();
        $this->measured($this->wells[0], 1, ['sample_type' => 'soil'], ['unit' => 'mg/kg']);
        $soil = $this->analysis(filters: ['environment' => 'soil', 'accepted' => ['methods']]);
        $summer = $this->analysis(filters: ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $this->results($this->sample(['sampling_site_id' => $this->wells[0]->id, 'sample_type' => 'groundwater', 'collection_date' => '2026-01-10']), ['Pb' => 1]);
        $lead = $this->analysis(filters: ['metal_id' => self::metal('Pb')]);
        $this->assertSame([1, 1, 1, 1], array_map($this->versions(...), [$same, $soil, $summer, $lead]));

        $this->measured($this->wells[1], 9, ['collection_date' => '2026-02-01']);
        $this->assertSame([2, 1, 1, 1], array_map($this->versions(...), [$same, $soil, $summer, $lead]));
        // Another project
        $other = $this->site(['project_id' => Project::factory()->create()->id]);
        $this->results($this->sample(['project_id' => $other->project_id, 'sampling_site_id' => $other->id, 'sample_type' => 'groundwater']), ['As' => 9]);
        $this->assertSame(2, $this->versions($same));
    }

    public function test_an_import_of_many_results_is_one_calculation(): void
    {
        $analysis = $this->analysis();
        Queue::fake([CalculateSpatialAnalysis::class]);
        DB::transaction(function () {
            foreach (range(1, 60) as $i) {
                $this->measured($this->wells[$i % 5], $i, ['collection_date' => '2026-02-01']);
            }
        });
        Queue::assertPushed(CalculateSpatialAnalysis::class, 1);
        $this->assertSame([true, 'queued', 2], [$analysis->refresh()->is_outdated, $analysis->status, $analysis->revision]);
        // The next change finds it waiting.
        $this->measured($this->wells[0], 5);
        Queue::assertPushed(CalculateSpatialAnalysis::class, 1);
    }

    public function test_nothing_happens_after_a_rollback(): void
    {
        $analysis = $this->analysis();
        $this->live($this->manager);
        DB::beginTransaction();
        $this->measured($this->wells[0], 99);
        DB::rollBack();
        $this->assertSame([1, false], [$this->versions($analysis), $analysis->refresh()->is_outdated]);
        Event::assertNotDispatched(SpatialAnalysisChanged::class);
        // The next change still works.
        $this->measured($this->wells[0], 98);
        $this->assertSame(2, $this->versions($analysis));
    }

    public function test_moved_and_removed_sites_and_changed_samples(): void
    {
        $analysis = $this->analysis();
        $this->wells[0]->update(['description' => 'Next to the school']);
        $this->assertSame(1, $this->versions($analysis));
        $this->wells[0]->update(['latitude' => 23.7777]);
        $this->assertSame('A site was moved', $this->answer($analysis)['reason']);
        $this->assertSame(23.7777, $this->answer($analysis)['inputs'][0]['lat']);
        $this->wells[4]->delete();
        $this->assertSame(['A site was removed', 4], [$this->answer($analysis)['reason'], $this->answer($analysis)['sites_count']]);
        $this->wells[1]->samples()->firstOrFail()->update(['collection_date' => '2026-01-20']);
        $this->assertSame('A sample was changed', $this->answer($analysis)['reason']);
    }

    public function test_a_change_of_a_limit_or_the_study_area_updates_what_uses_it(): void
    {
        foreach ($this->wells as $i => $well) {
            $this->measured($well, $i + 1, ['sample_type' => 'surface_water']);
        }
        $options = $this->actingAs($this->manager)->ask('GET', "{$this->path}/spatial-options?environment=surface_water&metal_id=".self::metal())->json('data.limits');
        $limit = StandardLimit::query()->findOrFail($options[0]['id']);
        $with = $this->analysis(settings: ['limit' => ['from' => 'standard', 'ids' => [$limit->id]]], filters: ['environment' => 'surface_water']);
        $without = $this->analysis(filters: ['environment' => 'surface_water']);
        $this->useOrganization(null);
        $limit->update(['notes' => 'Checked again']);
        $this->useOrganization($this->org);
        $this->assertSame([2, 1], [$this->versions($with), $this->versions($without)]);
    }

    public function test_a_project_on_hold_is_not_calculated_until_it_is_active_again(): void
    {
        $analysis = $this->analysis();
        $this->setStatus('on_hold');
        $this->measured($this->wells[0], 50, ['collection_date' => '2026-02-01']);
        $this->assertSame([1, true, 'outdated'], [$this->versions($analysis), $analysis->refresh()->is_outdated, $analysis->state()]);
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/run")->assertConflict();
        $this->setStatus('active');
        $this->assertSame([2, 'live'], [$this->versions($analysis), $analysis->refresh()->state()]);
    }

    public function test_messages_say_what_to_load_and_nothing_more(): void
    {
        $analysis = $this->analysis();
        $this->live($this->manager, $this->researcher);
        $this->measured($this->wells[0], 50, ['collection_date' => '2026-02-01']);

        $sent = Event::dispatched(SpatialAnalysisChanged::class)->map(fn (array $args) => $args[0]);
        $this->assertSame(['queued', 'running', 'ready'], $sent->pluck('status')->all());
        $this->assertSame(['id' => $analysis->id, 'version' => 2, 'status' => 'ready', 'outdated' => false], $sent->last()->broadcastWith());
        $this->assertSame(["private-spatial.{$this->org->id}.{$this->project->id}.{$this->manager->id}", "private-spatial.{$this->org->id}.{$this->project->id}.{$this->researcher->id}"], array_map(strval(...), $sent->last()->broadcastOn()));
    }

    public function test_only_people_who_may_see_the_analysis_get_messages(): void
    {
        $analysis = $this->analysis();
        $stranger = $this->newcomer();
        $this->live($this->manager, $this->viewer, $stranger, $this->analyst);
        $told = function () use ($analysis) {
            Event::fake([SpatialAnalysisChanged::class]);
            app(LiveChannels::class)->tell($analysis->id);

            return Event::dispatched(SpatialAnalysisChanged::class)->flatMap(fn (array $args) => array_map(fn ($c) => (int) substr(strrchr((string) $c, '.'), 1), $args[0]->broadcastOn()))->all();
        };
        $this->assertSame([$this->manager->id, $this->analyst->id], $told());
        $this->ask('POST', "/spatial-analyses/{$analysis->id}/share", ['shared' => true])->assertOk();
        $this->assertSame([$this->manager->id, $this->viewer->id, $this->analyst->id], $told());
        // Removed while the page is still open.
        $this->ask('DELETE', "{$this->path}/members/{$this->analyst->id}")->assertSuccessful();
        $this->assertSame([$this->manager->id, $this->viewer->id], $told());
        $this->viewer->forceFill(['status' => 'suspended'])->save();
        $this->assertSame([$this->manager->id], $told());
    }

    public function test_the_channel_is_signed_only_for_its_owner_in_the_project(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'key', 'broadcasting.connections.reverb.secret' => 'secret', 'broadcasting.connections.reverb.app_id' => '1', 'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http']]);
        $ask = fn (User $as, string $channel, ?int $org = null) => $this->actingAs($as)->ask('POST', '/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => $channel], $org);
        $own = fn (User $user, ?int $project = null, ?int $org = null) => 'private-spatial.'.($org ?? $this->org->id).'.'.($project ?? $this->project->id).".{$user->id}";

        $this->assertSame('key:'.hash_hmac('sha256', '1.2:'.$own($this->viewer), 'secret'), $ask($this->viewer, $own($this->viewer))->assertOk()->json('data.auth'));
        $ask($this->viewer, $own($this->manager))->assertForbidden();
        $ask($this->viewer, 'private-users.1')->assertForbidden();
        $stranger = $this->newcomer();
        $ask($stranger, $own($stranger))->assertForbidden();
        $owner = $this->user(UserRole::ProjectManager);
        $elsewhere = Organization::factory()->create();
        $this->member(OrganizationRole::Owner, $elsewhere, user: $owner);
        $ask($owner, $own($owner), $elsewhere->id)->assertForbidden();
        $ask($owner, $own($owner, org: $elsewhere->id), $elsewhere->id)->assertForbidden();
        $ask($owner, $own($owner))->assertNotFound();
    }

    public function test_after_a_lost_connection_the_status_says_what_is_new(): void
    {
        $analysis = $this->analysis();
        $this->ask('GET', '/broadcasting/config')->assertOk()->assertJsonPath('data.live', null);
        $this->measured($this->wells[0], 50, ['collection_date' => '2026-02-01']);
        $this->ask('GET', "/spatial-analyses/{$analysis->id}/status")->assertOk()->assertJsonPath('data.result_version', 2)->assertJsonPath('data.state', 'live');
    }

    public function test_an_unreachable_websocket_server_stops_nothing(): void
    {
        $analysis = $this->analysis();
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1', 'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http'], 'client_options' => ['connect_timeout' => 1, 'timeout' => 1]]]);
        $this->withoutExceptionHandling();
        app(SpatialRuns::class)->outdate($analysis, 'Results changed');
        $this->assertSame(2, $this->versions($analysis));
    }
}
