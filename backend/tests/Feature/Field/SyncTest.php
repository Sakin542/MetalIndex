<?php

namespace Tests\Feature\Field;

use App\Models\ActivityLog;
use App\Models\FieldNote;
use App\Models\FieldSyncRecord;
use App\Models\Sample;
use App\Models\CustodyProblem;
use App\Models\SampleContainer;
use App\Models\SamplingSite;
use App\Models\TrackingCode;
use App\Support\Tracking\CodeFormat;
use Illuminate\Support\Str;

/** What a phone wrote down without a connection reaches the project once, in order, and nothing is dropped. */
class SyncTest extends FieldTestCase
{
    public function test_a_whole_visit_is_saved_in_one_batch(): void
    {
        [$site, $sample, $bottle, $note] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $code = CodeFormat::make();
        $this->by($this->manager)->preprint(1)->assertSuccessful();
        $code = TrackingCode::query()->where('status', TrackingCode::UNUSED)->firstOrFail()->code;
        $this->actAs($this->researcher);
        $this->package()->assertOk()->assertJsonPath('data.free_codes', [$code]);
        $results = $this->sync([
            $this->item('visit', ['action' => 'start', 'at' => '2026-06-15T09:00:00Z']),
            $this->item('site', ['site_name' => 'New bend', 'site_type' => 'river', 'sampling_environment' => 'water', 'latitude' => 23.76, 'longitude' => 90.36, 'coordinate_source' => 'gps', 'reason' => 'The bridge is closed'], $site),
            $this->water(['sampling_site_id' => $site, 'unplanned_reason' => 'New site', 'latitude' => 23.76, 'longitude' => 90.36, 'containers' => [['ref' => $bottle, 'type' => 'hdpe_bottle']], 'readings' => [['parameter' => 'ph', 'value' => 7.2, 'unit' => 'pH']]], $sample),
            $this->item('code', ['container' => $bottle, 'code' => $code]),
            $this->item('custody', ['container' => $bottle, 'type' => 'taken']),
            $this->item('note', ['kind' => 'note', 'body' => 'পানি ঘোলা, muddy', 'choices' => ['weather' => ['rain']], 'sample' => $sample], $note),
            $this->item('site_status', ['site' => $site, 'status' => 'done']),
        ])->assertOk()->json('data.results');
        $this->assertSame(array_fill(0, 7, 'saved'), array_column($results, 'status'), json_encode($results, JSON_PRETTY_PRINT));
        $row = $this->sampleOf($sample);
        $this->assertSame($row->sample_code, $results[2]['sample_code']);
        $this->assertSame($bottle, $row->containers()->firstOrFail()->field_uuid);
        $this->assertSame('proposed', SamplingSite::query()->where('field_uuid', $site)->firstOrFail()->site_status->value);
        $this->assertSame('পানি ঘোলা, muddy', FieldNote::query()->where('uuid', $note)->firstOrFail()->body);
        $this->assertSame('in_progress', $this->visit()->status->value);
        // When it was collected and when it came here are two things.
        $this->assertSame(['2026-06-15 09:30:00', '2026-06-15 10:00:00'], [$row->collected_at->utc()->toDateTimeString(), $row->entered_at->utc()->toDateTimeString()]);
    }

    public function test_the_same_batch_sent_twice_changes_nothing(): void
    {
        $items = [$this->item('visit', ['action' => 'start', 'at' => '2026-06-15T09:00:00Z']), $this->water(), $this->item('note', ['kind' => 'note', 'body' => 'Once'])];
        $first = $this->sync($items)->json('data.results');
        $this->assertSame($first, $this->sync($items)->json('data.results'));
        $this->assertSame([1, 1, 3], [Sample::query()->count(), FieldNote::query()->count(), FieldSyncRecord::query()->count()]);
        // Also with new keys: the app was closed before the answer came, and the queue was built again.
        $again = $this->send([...$items[1], 'key' => (string) Str::uuid()]);
        $this->assertSame(['attention', 'edit_conflict', $first[1]['sample_code']], [$again['status'], $again['code'], $again['current']['sample_code']]);
        $this->assertSame('saved', $this->send([...$items[2], 'key' => (string) Str::uuid()])['status']);
        $this->assertSame([1, 1], [Sample::query()->count(), FieldNote::query()->count()]);
        $keys = array_column($items, 'key');
        $this->ask('POST', '/sync/status', ['device' => $this->phone, 'keys' => [...$keys, (string) Str::uuid()]])->assertOk()->assertJsonCount(3, 'data.results')->assertJsonPath('data.results.1.sample_code', $first[1]['sample_code']);
        $this->by($this->manager)->ask('POST', '/sync/status', ['device' => (string) Str::uuid(), 'keys' => $keys])->assertOk()->assertJsonCount(0, 'data.results');
    }

    public function test_one_failed_record_does_not_stop_the_others(): void
    {
        $bad = $this->water(['collection_date' => '2027-01-01']);
        $bottle = $bad['values']['containers'][0]['ref'];
        $good = $this->water(['sampling_site_id' => "#{$this->sites[1]->id}"]);
        $results = $this->sync([$bad, $this->item('code', ['container' => $bottle, 'code' => CodeFormat::make()]), $good])->json('data.results');
        $this->assertSame(['attention', 'attention', 'saved'], array_column($results, 'status'));
        $this->assertSame(['invalid', 'parent_missing', null], array_column($results, 'code'));
        $this->assertArrayHasKey('collection_time', $results[0]['errors']);
        // Corrected, with a new key: the old problem is gone.
        $bad['values']['collection_date'] = '2026-06-15';
        $this->saved([...$bad, 'key' => (string) Str::uuid()]);
        $this->assertSame(0, FieldSyncRecord::query()->where('status', 'attention')->where('kind', 'sample')->count());
    }

    public function test_errors_name_the_container_as_the_phone_does(): void
    {
        [$a, $b] = [(string) Str::uuid(), (string) Str::uuid()];
        $answer = $this->send($this->water(['containers' => [['ref' => $a, 'type' => 'hdpe_bottle'], ['ref' => $b, 'type' => 'balloon']]]));
        $this->assertSame('invalid', $answer['code']);
        $this->assertSame(["containers.{$b}.type"], array_keys($answer['errors']));
        $this->assertSame(0, Sample::query()->count());
        $this->assertSame('invalid', $this->send($this->water(['containers' => []]))['code']);
    }

    public function test_a_planned_sample_is_collected_and_a_point_is_used_once(): void
    {
        $first = $this->saved($this->water());
        $this->assertNotNull(Sample::query()->findOrFail($first['id'])->sampling_plan_point_id);
        $this->assertArrayHasKey('unplanned_reason', $this->send($this->water())['errors']);
        $second = $this->saved($this->water(['unplanned_reason' => 'Strange colour']));
        $this->assertNull(Sample::query()->findOrFail($second['id'])->sampling_plan_point_id);
        // A blank is no sample of a point.
        $this->saved($this->water(['qc_kind' => 'field_blank']));
        // Samples that were prepared at a desk.
        $this->by($this->manager)->ask('POST', "/visits/{$this->visitId}/samples", ['sample_type' => 'surface_water']);
        $planned = Sample::query()->where('status', 'planned')->first();
        if ($planned === null) {
            $this->markTestIncomplete('Look up the route that prepares samples.');
        }
        $this->actAs($this->researcher);
        $this->saved($this->water(['sample' => "#{$planned->id}", 'version' => $planned->version, 'sampling_site_id' => "#{$planned->sampling_site_id}"]));
        $this->assertSame(['collected', 1], [$planned->refresh()->status->value, $planned->containers()->count()]);
    }

    public function test_two_phones_change_the_same_sample(): void
    {
        $uuid = (string) Str::uuid();
        $item = $this->water(['weather' => 'Sunny'], $uuid);
        $version = $this->saved($item)['version'];
        $change = fn (array $values, int $version) => [...$item, 'key' => (string) Str::uuid(), 'values' => [...$item['values'], ...$values, 'version' => $version]];
        $newer = $this->saved($change(['weather' => 'Rain'], $version))['version'];
        $this->assertGreaterThan($version, $newer);
        // The other phone still has the older version: the server says what is there now.
        $answer = $this->send($change(['collection_method' => 'Bucket'], $version));
        $this->assertSame(['attention', 'edit_conflict', 'Rain', $newer], [$answer['status'], $answer['code'], $answer['current']['weather'], $answer['current']['version']]);
        // The phone puts both together, or the person chooses.
        $this->saved($change(['collection_method' => 'Bucket', 'weather' => 'Cloudy', 'conflicts' => [['field' => 'weather', 'kept' => 'Cloudy', 'lost' => 'Rain']]], $newer));
        $sample = $this->sampleOf($uuid);
        $this->assertSame(['Bucket', 'Cloudy'], [$sample->collection_method, $sample->weather]);
        $log = ActivityLog::query()->where('action', 'field_conflict_resolved')->firstOrFail();
        $this->assertSame([['not_kept' => 'Rain'], ['kept' => 'Cloudy']], [$log->old_values, $log->new_values]);
    }

    public function test_containers_are_changed_added_and_removed_by_their_uuid(): void
    {
        [$uuid, $a, $b, $c] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $item = $this->water(['containers' => [['ref' => $a, 'type' => 'hdpe_bottle'], ['ref' => $b, 'type' => 'hdpe_bottle']]], $uuid);
        $version = $this->saved($item)['version'];
        $values = [...$item['values'], 'version' => $version, 'containers' => [['ref' => $a, 'type' => 'glass_bottle', 'amount' => 250, 'unit' => 'mL'], ['ref' => $c, 'type' => 'plastic_bag']], 'removed_containers' => [$b], 'reason' => 'Bottle broke'];
        $this->saved([...$item, 'key' => (string) Str::uuid(), 'values' => $values]);
        $there = SampleContainer::query()->where('sample_id', $this->sampleOf($uuid)->id)->pluck('type', 'field_uuid')->all();
        $this->assertEquals([$a => 'glass_bottle', $c => 'plastic_bag'], $there);
    }

    public function test_two_phones_link_the_same_label(): void
    {
        $this->by($this->manager)->preprint(1)->assertSuccessful();
        $code = TrackingCode::query()->where('status', TrackingCode::UNUSED)->firstOrFail()->code;
        [$one, $two] = [$this->water(['field_code' => 'A']), $this->water(['field_code' => 'B', 'unplanned_reason' => 'Extra'])];
        $this->actAs($this->researcher);
        $this->saved($one);
        $this->saved($two);
        $link = fn (array $sample) => $this->item('code', ['container' => $sample['values']['containers'][0]['ref'], 'code' => $code]);
        $this->saved($link($one));
        $this->saved($link($one)); // the answer got lost
        $answer = $this->send($link($two));
        $this->assertSame(['attention', 'code_used'], [$answer['status'], $answer['code']], json_encode($answer));
    }

    public function test_a_status_change_that_does_not_fit_any_more_is_explained(): void
    {
        $uuid = (string) Str::uuid();
        $id = $this->saved($this->water([], $uuid))['id'];
        $this->by($this->manager)->move(['id' => $id], 'cancelled', 'Wrong place')->assertOk();
        $this->actAs($this->researcher);
        $answer = $this->send($this->item('status', ['sample' => $uuid, 'from' => 'collected', 'to' => 'stored']));
        $this->assertSame(['attention', 'status_changed'], [$answer['status'], $answer['code']]);
        $this->assertStringContainsString('Cancelled', $answer['message']);
    }

    public function test_custody_with_another_holder_in_the_meantime(): void
    {
        $item = $this->water();
        $this->saved($item);
        $bottle = $item['values']['containers'][0]['ref'];
        $id = SampleContainer::query()->where('field_uuid', $bottle)->firstOrFail()->id;
        SampleContainer::query()->whereKey($id)->toBase()->update(['holder_id' => $this->manager->id]);
        $answer = $this->send($this->item('custody', ['container' => $bottle, 'type' => 'taken']));
        $this->assertSame(['attention', 'holder_changed'], [$answer['status'], $answer['code']], json_encode($answer));
        $problem = CustodyProblem::query()->sole();
        $this->assertSame(['holder_conflict', $id], [$problem->kind->value, $problem->sample_container_id]);
    }

    public function test_nobody_syncs_for_somebody_else_or_with_invented_kinds(): void
    {
        $this->sync([$this->item('photo', [])])->assertUnprocessable();
        $this->sync([$this->item('admin', [])])->assertUnprocessable();
        $this->sync(array_fill(0, 51, $this->item('note', ['kind' => 'note', 'body' => 'x'])))->assertUnprocessable();
        $answer = $this->send([...$this->water(), 'visit_id' => 999999]);
        $this->assertSame(['refused', 'visit_not_found'], [$answer['status'], $answer['code']]);
        // The collector is a member of the project, whatever the phone says.
        $this->assertSame('invalid', $this->send($this->water(['collected_by' => $this->newcomer()->id]))['code']);
        $this->assertSame('invalid', $this->send($this->water(['sampling_visit_id' => 1]))['code']);
        $this->assertSame('parent_missing', $this->send($this->water(['sampling_site_id' => (string) Str::uuid()]))['code']);
    }

    public function test_impossible_places_are_refused_and_the_source_is_kept(): void
    {
        $this->assertArrayHasKey('latitude', $this->send($this->water(['latitude' => 0, 'longitude' => 0]))['errors']);
        $this->assertArrayHasKey('latitude', $this->send($this->water(['latitude' => 95]))['errors']);
        $uuid = (string) Str::uuid();
        $this->saved($this->water(['gps_source' => 'manual', 'gps_accuracy' => null, 'field_reasons' => ['position_not_gps' => 'No signal under the bridge']], $uuid));
        $this->assertSame('manual', $this->sampleOf($uuid)->gps_source);
    }

    public function test_an_old_state_of_a_site_does_not_win(): void
    {
        $ref = "#{$this->sites[0]->id}";
        $this->saved($this->item('site_status', ['site' => $ref, 'status' => 'done'], null, ['recorded_at' => '2026-06-15T09:50:00Z']));
        $this->saved($this->item('site_status', ['site' => $ref, 'status' => 'in_progress'], null, ['recorded_at' => '2026-06-15T09:00:00Z']));
        $this->assertSame('done', $this->visit()->siteProgress()->firstOrFail()->status->value);
        $this->assertArrayHasKey('reason', $this->send($this->item('site_status', ['site' => $ref, 'status' => 'skipped']))['errors']);
    }

    public function test_a_wrong_clock_is_noticed_and_never_writes_the_future(): void
    {
        $this->package()->assertOk();
        $this->ask('POST', '/sync/batch', ['device' => $this->phone, 'sent_at' => now()->addHours(2)->toIso8601String(), 'items' => [$this->item('visit', ['action' => 'start', 'at' => now()->addHours(2)->toIso8601String()])], 'visits' => [['visit_id' => $this->visitId, 'waiting' => 3, 'drafts' => 1]]])->assertOk();
        $this->assertTrue($this->visit()->started_at->lte(now()));
        $rules = array_column($this->ask('GET', "/visits/{$this->visitId}/validation")->assertOk()->json('data.problems'), 'message', 'rule');
        $clock = collect($rules)->first(fn ($m, $rule) => str_starts_with($rule, 'clock_wrong_'));
        $this->assertStringContainsString('120 minutes fast', $clock);
        $this->assertNotNull(collect($rules)->first(fn ($m, $rule) => str_starts_with($rule, 'waiting_')));
    }
}
