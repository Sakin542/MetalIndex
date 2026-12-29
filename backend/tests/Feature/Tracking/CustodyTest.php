<?php

namespace Tests\Feature\Tracking;

use App\Exceptions\ImmutableRecordException;
use App\Models\ActivityLog;
use App\Models\CustodyEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** It is 15 June 2026, 10:00 UTC. */
class CustodyTest extends TrackingTestCase
{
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
        $this->custody($id, 'stored', ['location' => 'Fridge 2'])->assertCreated()->assertJsonPath('data.container.holder', null)->assertJsonPath('data.container.last_location', 'Fridge 2');
        $this->assertSame('collected', $this->box1($id)->sample->status->value, 'The status of the sample stays.');
        $this->ask('GET', "/containers/{$id}/custody-events")->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.type', 'stored');
    }

    public function test_nobody_writes_in_the_name_of_somebody_else(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['user_id' => $this->manager->id, 'occurred_at' => '2020-01-01'])->assertCreated();
        $event = CustodyEvent::query()->sole();
        $this->assertSame($this->researcher->id, $event->user_id);
        $this->assertSame('2026-06-15 10:00:00', $event->occurred_at->utc()->toDateTimeString());
    }

    public function test_a_container_that_somebody_has_needs_a_confirmation_and_a_note(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken')->assertCreated();
        // The page of the manager still shows that nobody has it.
        $this->by($this->manager)->custody($id, 'taken', ['note' => 'Mine'])->assertConflict()->assertJsonPath('code', 'holder_changed');
        $this->custody($id, 'taken', ['holder_seen' => $this->researcher->id])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->assertSame(0, $this->notices($this->researcher, 'custody_conflict'));
        $this->custody($id, 'taken', ['holder_seen' => $this->researcher->id, 'note' => 'Handed over at the car'])->assertCreated()->assertJsonPath('data.container.holder.id', $this->manager->id);
        $this->assertSame(1, $this->notices($this->researcher, 'custody_conflict'));
        $entries = $this->ask('GET', "/samples/{$this->box1($id)->sample_id}/timeline?kinds[]=custody")->json('data.entries');
        $this->assertStringContainsString("Was with {$this->researcher->name}", $entries[0]['details']);
    }

    public function test_the_second_of_two_people_sees_the_first(): void
    {
        $id = $this->bottles()[0];
        // Both opened the page while nobody had it.
        $this->by($this->researcher)->custody($id, 'taken', ['holder_seen' => null])->assertCreated();
        $this->by($this->manager)->custody($id, 'taken', ['holder_seen' => null])->assertConflict()->assertJsonPath('message', "{$this->researcher->name} has this container now. Look at it again and confirm.");
        $this->assertSame($this->researcher->id, $this->box1($id)->holder_id);
        $this->assertSame(1, CustodyEvent::query()->count());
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
        $first = $this->custody($id, 'taken', ['request_key' => $key])->assertCreated()->json('data.event.id');
        $this->assertSame($first, $this->custody($id, 'taken', ['request_key' => $key])->assertCreated()->json('data.event.id'));
        $this->assertSame(1, CustodyEvent::query()->count());
        $this->custody($id, 'taken', ['request_key' => null])->assertUnprocessable();
    }

    public function test_the_clock_of_the_device_is_kept_when_it_is_different(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->custody($a, 'taken', ['device_at' => '2026-06-15T10:00:30Z'])->assertCreated()->assertJsonPath('data.event.device_at', null);
        $this->custody($b, 'taken', ['device_at' => '2026-06-15T09:00:00Z'])->assertCreated();
        $this->assertSame('2026-06-15 09:00:00', CustodyEvent::query()->where('sample_container_id', $b)->sole()->device_at->utc()->toDateTimeString());
    }

    public function test_a_wrong_entry_is_corrected_by_a_new_one(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['location' => 'Car'])->assertCreated();
        $wrong = $this->custody($id, 'stored', ['location' => 'Fridge 1'])->json('data.event.id');
        $fix = fn (array $values) => $this->ask('POST', "/custody-events/{$wrong}/correct", ['request_key' => (string) Str::uuid(), ...$values]);
        $fix(['location' => 'Fridge 2'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $fix(['location' => 'Fridge 2', 'note' => 'Wrong fridge'])->assertCreated()->assertJsonPath('data.container.last_location', 'Fridge 2')->assertJsonPath('data.container.holder', null);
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
        $this->custody($id, 'taken')->assertCreated();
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
        [$a, $b, $c] = $this->bottles(3);
        $this->by($this->researcher)->custody($b, 'taken')->assertCreated();
        $other = $this->foreignContainer();
        $key = (string) Str::uuid();
        $send = fn () => $this->by($this->manager)->ask('POST', '/custody-events/batch', ['type' => 'stored', 'location' => 'Fridge', 'request_key' => $key, 'items' => array_map(fn (int $id) => ['container_id' => $id, 'holder_seen' => null], [$a, $b, $c, $other, 999999])]);
        $send()->assertOk()->assertJsonPath('meta', ['done' => 2, 'failed' => 3])->assertJsonPath('data.1.code', 'holder_changed')->assertJsonPath('data.3.message', 'Sample not found.')->assertJsonPath('data.4.message', 'Sample not found.');
        $send()->assertJsonPath('meta.done', 2);
        $this->assertSame(3, CustodyEvent::query()->count(), 'Sending twice changes nothing.');
        $this->assertSame('Fridge', $this->box1($c)->last_location);
        $this->assertNull($this->box1($b)->last_location);
    }

    public function test_a_batch_sends_one_message_to_the_person_who_had_them(): void
    {
        $ids = $this->bottles(3);
        array_map(fn (int $id) => $this->by($this->researcher)->custody($id, 'taken')->assertCreated(), $ids);
        $this->by($this->manager)->ask('POST', '/custody-events/batch', ['type' => 'taken', 'note' => 'To the lab', 'request_key' => (string) Str::uuid(), 'items' => array_map(fn (int $id) => ['container_id' => $id, 'holder_seen' => $this->researcher->id], $ids)])->assertJsonPath('meta.done', 3);
        $this->assertSame(1, $this->notices($this->researcher, 'custody_conflict'));
        $this->assertStringContainsString('and 2 more', $this->researcher->notifications()->where('type', 'custody_conflict')->first()->data['message']);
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

    public function test_projects_on_hold_go_on_and_closed_ones_only_show_the_history(): void
    {
        $id = $this->bottles()[0];
        $code = $this->code($id);
        $this->setStatus('on_hold');
        $this->fresh();
        $this->by($this->researcher)->custody($id, 'taken')->assertCreated();
        $this->labels(['container_ids' => [$id]])->assertConflict();
        $this->by($this->manager)->ask('POST', "/codes/{$code->id}/replace", ['reason' => 'x'])->assertConflict();
        foreach (['completed', 'archived'] as $status) {
            $this->setStatus($status);
            $this->fresh();
            $this->custody($id, 'checked', ['holder_seen' => $this->researcher->id, 'note' => 'x'])->assertConflict();
            $this->labels(['container_ids' => [$id]])->assertConflict();
            $this->ask('GET', "/samples/{$this->box1($id)->sample_id}/timeline")->assertOk()->assertJsonPath('data.containers.0.can.custody', false);
        }
        $this->assertSame(1, ActivityLog::query()->where('action', 'custody_event_added')->count());
    }
}
