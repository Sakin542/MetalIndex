<?php

namespace Tests\Feature\Custody;

use App\Enums\CustodyState;
use App\Enums\SampleStatus;
use App\Models\CustodyEvent;
use App\Models\Sample;
use App\Models\SampleContainer;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tracking\TrackingTestCase;

/** The first entry comes from the field record, and follows it. */
class FirstEntryTest extends TrackingTestCase
{
    /** As samples from before STEP 17 are. */
    private function forget(int ...$containers): void
    {
        SampleContainer::query()->whereKey($containers)->toBase()->update(['last_event_id' => null, 'last_event_at' => null, 'holder_id' => null, 'custody_state' => null, 'custody_sequence' => 0, 'custody_fingerprint' => null, 'created_at' => now()->subYear()]);
        DB::table('custody_events')->whereIn('sample_container_id', $containers)->delete();
        Sample::query()->toBase()->update(['entered_at' => now()->subYear()]);
    }

    public function test_the_collection_is_the_first_entry(): void
    {
        $id = $this->bottles()[0];
        $event = CustodyEvent::query()->where('sample_container_id', $id)->sole();
        $this->assertSame(['collected', $this->researcher->id, 'collection', '2026-06-14 03:30'], [$event->type->value, $event->to_user_id, $event->source, $event->occurred_at->utc()->format('Y-m-d H:i')]);
        $this->assertSame([CustodyState::Held, $this->researcher->id], [$this->box1($id)->custody_state, $this->box1($id)->holder_id]);
    }

    public function test_a_planned_sample_has_no_entry_until_it_is_collected(): void
    {
        $sample = $this->add(['status' => 'planned', 'planned_date' => '2026-06-20', 'collection_date' => null, 'collection_time' => null, 'collected_timezone' => null, 'collected_by' => null]);
        $this->assertSame(0, CustodyEvent::query()->count());
        $this->edit($sample, $this->record(['containers' => null, 'status' => 'collected']))->assertOk();
        $this->move($sample, 'collected');
        $this->assertSame(1, CustodyEvent::query()->count());
    }

    public function test_a_corrected_collector_is_a_new_entry(): void
    {
        $sample = $this->add();
        $this->edit($sample, ['collected_by' => $this->manager->id])->assertOk();
        [$old, $fix] = CustodyEvent::query()->orderBy('id')->get()->all();
        $this->assertSame([$this->researcher->id, $old->id, $this->manager->id], [$old->to_user_id, $fix->corrects_id, $fix->to_user_id]);
        $this->assertSame($this->manager->id, SampleContainer::query()->sole()->holder_id);
    }

    public function test_a_status_set_by_hand_moves_the_containers_and_back(): void
    {
        $sample = $this->add();
        $this->move($sample, 'stored')->assertOk();
        $this->assertSame(CustodyState::Stored, SampleContainer::query()->sole()->custody_state);
        $this->move($sample, 'collected', 'A mistake')->assertOk();
        $this->assertSame(CustodyState::Held, SampleContainer::query()->sole()->custody_state);
        $this->move($sample, 'lost', 'Fell into the river')->assertOk();
        $this->assertSame(CustodyState::Lost, SampleContainer::query()->sole()->custody_state);
        $this->assertSame(4, CustodyEvent::query()->count()); // collected, stored, not stored, lost: and nothing was removed
    }

    public function test_the_command_shows_first_and_writes_only_what_the_record_says(): void
    {
        $good = $this->bottles(2);
        $stored = $this->bottles()[0];
        [$noTime, $sent] = [$this->bottles()[0], $this->bottles()[0]];
        $this->forget(...$good, ...[$stored, $noTime, $sent]);
        Sample::query()->whereKey($this->box1($stored)->sample_id)->toBase()->update(['status' => 'stored']);
        Sample::query()->whereKey($this->box1($noTime)->sample_id)->toBase()->update(['collected_at' => null, 'collection_time' => null]);
        Sample::query()->whereKey($this->box1($sent)->sample_id)->toBase()->update(['status' => 'received']);

        $this->artisan('metalindex:custody-start')->expectsOutputToContain('3 first entries can be created')->expectsOutputToContain('The time of the collection is missing')->assertSuccessful();
        $this->assertSame(0, CustodyEvent::query()->count());
        $this->artisan('metalindex:custody-start', ['--apply' => true])->assertFailed();
        $this->artisan('metalindex:custody-start', ['--apply' => true, '--by' => $this->manager->email])->expectsOutputToContain('3 first entries created')->assertSuccessful();

        $this->fresh();
        $this->assertSame(['collected', 'collected', 'collected', 'stored'], CustodyEvent::query()->pluck('type')->map->value->sort()->values()->all());
        $this->assertSame(['existing'], CustodyEvent::query()->distinct()->pluck('source')->all());
        $this->assertSame([null, null], [$this->box1($noTime)->custody_state, $this->box1($sent)->custody_state]);
        $this->assertSame([SampleStatus::Stored, SampleStatus::Received], [$this->box1($stored)->sample->status, $this->box1($sent)->sample->status]);
        $this->artisan('metalindex:custody-start')->expectsOutputToContain('0 first entries')->assertSuccessful();
    }
}
