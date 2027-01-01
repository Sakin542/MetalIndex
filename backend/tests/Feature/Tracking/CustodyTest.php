<?php

namespace Tests\Feature\Tracking;

use App\Exceptions\ImmutableRecordException;
use App\Models\ActivityLog;
use App\Models\CustodyEvent;
use App\Models\CustodyProblem;
use App\Models\SampleContainer;
use App\Models\StoragePlace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** It is 15 June 2026, 10:00 UTC. */
class CustodyTest extends TrackingTestCase
{
    /** Collected half an hour ago, so there is no gap yet. */
    protected function bottles(int $count = 1, array $values = []): array
    {
        return parent::bottles($count, ['collection_date' => '2026-06-15', 'collection_time' => '15:30', ...$values]);
    }

    private function notices(\App\Models\User $user, string $kind): int
    {
        return $user->notifications()->where('type', $kind)->count();
    }

    public function test_the_four_events_say_who_has_it_and_where_it_is(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['location' => ' Field car ', 'condition' => 'good', 'temperature' => 4.5, 'latitude' => 23.7, 'longitude' => 90.3])->assertCreated()
            ->assertJsonPath('data.container.holder.id', $this->researcher->id)->assertJsonPath('data.container.last_location', 'Field car')->assertJsonPath('data.event.temperature', 4.5);
        $this->custody($id, 'moved')->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->custody($id, 'moved', ['location' => 'Office'])->assertCreated()->assertJsonPath('data.container.holder.id', $this->researcher->id);
        $this->custody($id, 'checked')->assertCreated()->assertJsonPath('data.container.last_location', 'Office')->assertJsonPath('data.container.last_condition', 'good');
        $this->custody($id, 'stored', ['location' => 'Fridge 2'])->assertCreated()->assertJsonPath('data.container.holder.id', $this->researcher->id)->assertJsonPath('data.container.last_location', 'Fridge 2');
        $this->assertSame('stored', $this->box1($id)->sample->status->value, 'The status of the sample follows.');
        $this->ask('GET', "/containers/{$id}/custody-events")->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.4.type', 'collected')->assertJsonPath('data.4.to.person.id', $this->researcher->id)->assertJsonPath('data.4.source', 'collection')->assertJsonPath('data.0.type', 'stored');
    }

    public function test_nobody_writes_in_the_name_of_somebody_else(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['user_id' => $this->manager->id, 'occurred_at' => '2020-01-01'])->assertCreated();
        $event = CustodyEvent::query()->where('type', 'taken')->sole();
        $this->assertSame($this->researcher->id, $event->user_id);
        $this->assertSame('2026-06-15 10:00:00', $event->occurred_at->utc()->toDateTimeString());
    }

    public function test_nobody_takes_a_container_from_another_person(): void
    {
        $id = $this->bottles()[0];
        foreach (['taken', 'moved', 'stored'] as $type) {
            $this->by($this->manager)->custody($id, $type, ['note' => 'Mine', 'location' => 'Lab', 'holder_seen' => $this->researcher->id])->assertConflict()->assertJsonPath('code', 'holder_changed')
                ->assertJsonPath('message', "{$this->researcher->name} has this container now. It can only go to you with a transfer that you accept.");
        }
        $this->custody($id, 'checked')->assertCreated();
        $this->assertSame($this->researcher->id, $this->box1($id)->holder_id);
    }

    public function test_a_manager_takes_over_from_somebody_who_left(): void
    {
        $id = $this->bottles()[0];
        $this->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertSuccessful();
        $this->custody($id, 'taken')->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->custody($id, 'taken', ['note' => 'Found in the office'])->assertCreated()->assertJsonPath('data.container.holder.id', $this->manager->id);
        $this->assertSame('not_accepted', CustodyProblem::query()->sole()->kind->value);
    }

    public function test_what_is_in_storage_can_be_taken_by_the_team(): void
    {
        $id = $this->bottles()[0];
        $place = StoragePlace::query()->create(['kind' => 'fridge', 'code' => 'F1', 'name' => 'Fridge 1', 'path' => 'Fridge 1', 'responsible_id' => $this->manager->id]);
        SampleContainer::query()->whereKey($id)->toBase()->update(['custody_state' => 'stored', 'holder_id' => null, 'storage_place_id' => $place->id]);
        $this->by($this->researcher)->custody($id, 'taken')->assertCreated()->assertJsonPath('data.event.from.place.path', 'Fridge 1')->assertJsonPath('data.event.to.person.id', $this->researcher->id);
        // The second of two people sees the first.
        $this->by($this->manager)->custody($id, 'taken')->assertConflict()->assertJsonPath('code', 'holder_changed');
    }

    public function test_a_problem_needs_a_note_and_tells_the_managers(): void
    {
        $id = $this->bottles()[0];
        foreach (['damaged', 'leaking', 'seal_broken'] as $i => $condition) {
            $this->by($this->researcher)->custody($id, 'checked', ['condition' => $condition])->assertUnprocessable()->assertJsonValidationErrors('note');
            $this->custody($id, 'checked', ['condition' => $condition, 'note' => 'Cap'])->assertCreated();
            $this->assertSame($i + 1, $this->notices($this->manager, 'container_problem'));
        }
        $this->assertSame(0, $this->notices($this->researcher, 'container_problem'));
    }

    public function test_sending_twice_makes_one_entry(): void
    {
        $id = $this->bottles()[0];
        $key = (string) Str::uuid();
        $first = $this->by($this->researcher)->custody($id, 'taken', ['request_key' => $key])->assertCreated()->json('data.event.id');
        $this->assertSame($first, $this->custody($id, 'taken', ['request_key' => $key])->assertCreated()->json('data.event.id'));
        $this->assertSame(1, CustodyEvent::query()->where('type', 'taken')->count());
        $this->custody($id, 'taken', ['request_key' => null])->assertUnprocessable();
    }

    public function test_the_clock_of_the_device_is_kept_when_it_is_different(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->by($this->researcher)->custody($a, 'taken', ['device_at' => '2026-06-15T10:00:30Z'])->assertCreated()->assertJsonPath('data.event.device_at', null);
        $this->custody($b, 'taken', ['device_at' => '2026-06-15T09:00:00Z'])->assertCreated();
        $this->assertSame('2026-06-15 09:00:00', CustodyEvent::query()->where('sample_container_id', $b)->where('type', 'taken')->sole()->device_at->utc()->toDateTimeString());
    }

    public function test_a_wrong_entry_is_corrected_by_a_new_one(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['location' => 'Car'])->assertCreated();
        $wrong = $this->custody($id, 'stored', ['location' => 'Fridge 1'])->json('data.event.id');
        $fix = fn (array $values) => $this->ask('POST', "/custody-events/{$wrong}/correct", ['request_key' => (string) Str::uuid(), ...$values]);
        $fix(['location' => 'Fridge 2'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $fix(['location' => 'Fridge 2', 'note' => 'Wrong fridge'])->assertCreated()->assertJsonPath('data.container.last_location', 'Fridge 2');
        $fix(['did_not_happen' => true, 'note' => 'Never stored'])->assertCreated()->assertJsonPath('data.container.last_location', 'Car')->assertJsonPath('data.container.holder.id', $this->researcher->id);
        $this->assertSame('Fridge 1', CustodyEvent::query()->findOrFail($wrong)->location, 'The first entry stays.');
        $entry = collect($this->ask('GET', "/samples/{$this->box1($id)->sample_id}/timeline")->json('data.entries'))->firstWhere('key', "custody-{$wrong}");
        $this->assertNotNull($entry['corrected_by']);
        // Only the writer or a manager.
        $this->by($this->viewer)->ask('POST', "/custody-events/{$wrong}/correct", ['note' => 'x', 'request_key' => (string) Str::uuid()])->assertForbidden();
        $this->by($this->manager);
        $fix(['location' => 'Fridge 3', 'note' => 'Moved the fridge'])->assertCreated();
    }

    public function test_the_history_cannot_be_changed(): void
    {
        $id = $this->bottles()[0];
        $event = CustodyEvent::query()->sole();
        $this->assertThrows(fn () => $event->update(['note' => 'x']), ImmutableRecordException::class);
        $this->assertThrows(fn () => $event->fresh()->delete(), ImmutableRecordException::class);
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#custody-events|timeline|codes#', $route->uri()) === 1) {
                $this->assertSame([], array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE']), $route->uri());
            }
        }
    }

    public function test_a_batch_reports_each_container(): void
    {
        [$a, $c] = $this->bottles(2, ['collected_by' => $this->manager->id]);
        $b = $this->bottles()[0];
        $other = $this->foreignContainer();
        $key = (string) Str::uuid();
        $send = fn () => $this->by($this->manager)->ask('POST', '/custody-events/batch', ['type' => 'stored', 'location' => 'Fridge', 'request_key' => $key, 'items' => array_map(fn (int $id) => ['container_id' => $id], [$a, $b, $c, $other, 999999])]);
        $send()->assertOk()->assertJsonPath('meta', ['done' => 2, 'failed' => 3])->assertJsonPath('data.1.code', 'holder_changed')->assertJsonPath('data.3.message', 'Sample not found.')->assertJsonPath('data.4.message', 'Sample not found.');
        $send()->assertJsonPath('meta.done', 2);
        $this->assertSame(2, CustodyEvent::query()->where('type', 'stored')->count(), 'Sending twice changes nothing.');
        $this->assertSame('Fridge', $this->box1($c)->last_location);
        $this->assertNull($this->box1($b)->last_location);
    }

    public function test_a_batch_sends_one_message_to_the_managers(): void
    {
        $ids = $this->bottles(3);
        $this->by($this->researcher)->ask('POST', '/custody-events/batch', ['type' => 'checked', 'condition' => 'leaking', 'note' => 'The box fell', 'request_key' => (string) Str::uuid(), 'items' => array_map(fn (int $id) => ['container_id' => $id], $ids)])->assertJsonPath('meta.done', 3);
        $this->assertSame(1, $this->notices($this->manager, 'container_problem'));
        $this->assertStringContainsString('and 2 more', $this->manager->notifications()->where('type', 'container_problem')->first()->data['message']);
    }

    public function test_a_photo_is_cleaned_and_only_shown_to_people_with_access(): void
    {
        Storage::fake('local');
        $id = $this->bottles()[0];
        $event = $this->custody($id, 'checked', ['photo' => UploadedFile::fake()->image('cap.jpg', 600, 400)])->assertCreated()->assertJsonPath('data.event.has_photo', true)->json('data.event.id');
        $this->ask('GET', "/custody-events/{$event}/photo?size=thumb")->assertOk();
        $this->by($this->newcomer())->ask('GET', "/custody-events/{$event}/photo")->assertNotFound();
        $files = count(Storage::disk('local')->allFiles());
        $this->by($this->manager)->custody($id, 'checked', ['condition' => 'leaking', 'photo' => UploadedFile::fake()->image('b.jpg')])->assertUnprocessable();
        $this->assertCount($files, Storage::disk('local')->allFiles(), 'A picture of a refused entry does not stay.');
    }

    public function test_custody_goes_on_when_a_project_stops(): void
    {
        $id = $this->bottles()[0];
        $code = $this->code($id);
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            $this->fresh();
            $this->by($this->researcher)->custody($id, 'taken')->assertCreated();
            $this->labels(['container_ids' => [$id]])->assertConflict();
            $this->by($this->manager)->ask('POST', "/codes/{$code->id}/replace", ['reason' => 'x'])->assertConflict();
            $this->ask('GET', "/samples/{$this->box1($id)->sample_id}/timeline")->assertOk()->assertJsonPath('data.containers.0.can.custody', true);
        }
        $this->assertSame(3, ActivityLog::query()->where('action', 'custody_event_added')->count());
    }
}
