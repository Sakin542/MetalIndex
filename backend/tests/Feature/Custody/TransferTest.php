<?php

namespace Tests\Feature\Custody;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\CustodyEvent;
use App\Models\CustodyProblem;
use App\Models\SampleTransfer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class TransferTest extends CustodyTestCase
{
    public function test_custody_does_not_change_before_the_receiver_accepts(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->by($this->researcher);
        $draft = $this->prepare([$a, $b], ['type' => 'person', 'to_user_id' => $this->manager->id, 'reason' => 'Going on leave']);
        $this->assertSame(['draft', 'TR-2026-0001'], [$draft['state'], $draft['number']]);
        $sent = $this->dispatch($draft, ['seals' => ['S-1']])->assertOk()->json('data');
        $this->assertSame(['sent', ['S-1']], [$sent['state'], $sent['seals']]);
        $this->assertSame($this->researcher->id, $this->box1($a)->holder_id);
        $this->assertSame('collected', $this->sampleStatus($a));

        // Locked: nothing else can be done with it meanwhile.
        $this->custody($a, 'checked', ['condition' => 'good'])->assertConflict();
        $this->by($this->manager)->ask('GET', '/me/custody')->assertOk()->assertJsonCount(1, 'data.waiting')->assertJsonPath('data.held_count', 0);
        $accepted = $this->act('POST', "/transfers/{$sent['id']}/accept", [...$this->signed('M. Manager'), 'version' => $sent['version'], 'items' => [['container_id' => $a, 'result' => 'accepted', 'condition' => 'good'], ['container_id' => $b, 'result' => 'refused', 'reason' => 'It leaks']]])->assertOk();
        $accepted->assertJsonPath('data.state', 'partly_received')->assertJsonPath('data.receiver.id', $this->manager->id)->assertJsonCount(2, 'data.signatures');
        $this->assertSame([$this->manager->id, $this->researcher->id], [$this->box1($a)->holder_id, $this->box1($b)->holder_id]);
        $this->assertNull($this->box1($b)->open_transfer_id);
        $this->assertSame(['accepted', 'refused'], [last($this->entries($a)), last($this->entries($b))]);
        $this->assertTrue($this->researcher->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], 'answered')));
    }

    public function test_what_keeps_a_transfer_from_being_sent(): void
    {
        [$a] = $this->bottles();
        $this->by($this->researcher);
        $draft = $this->prepare([$a], ['to_laboratory_id' => null]);
        $this->ask('POST', "/transfers/{$draft['id']}/check")->assertOk()->assertJsonPath('data.errors.0', 'Choose the laboratory.');
        $this->dispatch($draft)->assertStatus(422)->assertJsonPath('code', 'transfer_not_ready');
        $draft = $this->act('PUT', "/transfers/{$draft['id']}", ['type' => 'laboratory', 'to_laboratory_id' => $this->laboratory->id, 'containers' => [['id' => $a]], 'version' => $draft['version']])->assertOk()->json('data');
        $this->dispatch($draft, ['warning_reason' => null])->assertStatus(422)->assertJsonPath('code', 'needs_reason');
        $this->dispatch([...$draft, 'version' => 1])->assertConflict();
        $this->dispatch($draft)->assertOk()->assertJsonPath('data.warning_reason', 'Checked by hand');

        // In one open transfer only, and only by who has it.
        $other = $this->prepare([$a]);
        $this->dispatch($other)->assertStatus(422);
        [$b] = $this->bottles();
        $this->assertStringContainsString('You do not have it', json_encode($this->dispatch($this->by($this->manager)->prepare([$b]))->assertStatus(422)->json('errors')));
    }

    public function test_a_planned_sample_cannot_be_sent(): void
    {
        $sample = $this->add(['status' => 'planned', 'planned_date' => '2026-06-20', 'collection_date' => null, 'collection_time' => null, 'collected_by' => null]);
        $draft = $this->prepare([$sample['containers'][0]['id']]);
        $this->assertStringContainsString('not collected yet', json_encode($this->dispatch($draft)->assertStatus(422)->json('errors')));
    }

    public function test_refusing_and_cancelling_give_it_back(): void
    {
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $this->assertSame('sent_to_laboratory', $this->sampleStatus($a));
        $this->act('POST', "/transfers/{$sent['id']}/cancel")->assertStatus(422);
        $this->act('POST', "/transfers/{$sent['id']}/refuse", ['reason' => 'No'])->assertForbidden();
        $this->by($this->analyst)->act('POST', "/transfers/{$sent['id']}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->act('POST', "/transfers/{$sent['id']}/refuse", ['reason' => 'The fridge is broken'])->assertOk()->assertJsonPath('data.state', 'refused');
        $this->assertSame([null, 'collected'], [$this->box1($a)->open_transfer_id, $this->sampleStatus($a)]);

        $sent = $this->onTheWay([$a]);
        $this->act('POST', "/transfers/{$sent['id']}/cancel", ['reason' => 'Wrong laboratory'])->assertOk()->assertJsonPath('data.state', 'cancelled');
        $this->by($this->analyst)->act('POST', "/transfers/{$sent['id']}/refuse", ['reason' => 'Late'])->assertConflict();
        $this->assertSame($this->researcher->id, $this->box1($a)->holder_id);
    }

    public function test_the_same_request_twice_is_done_once(): void
    {
        [$a] = $this->bottles();
        $this->by($this->researcher);
        $draft = $this->prepare([$a]);
        $key = (string) Str::uuid();
        $first = $this->dispatch($draft, key: $key)->assertOk()->json('data.version');
        $this->dispatch($draft, key: $key)->assertOk()->assertJsonPath('data.version', $first);
        $this->assertSame(1, CustodyEvent::query()->where('sample_container_id', $a)->where('type', 'sent')->count());
    }

    public function test_an_outside_carrier_and_laboratory_are_marked_not_verified(): void
    {
        $outside = $this->inLaboratory();
        [$a] = $this->bottles();
        $this->travel(40)->seconds(); // the forms send the time without seconds
        $minute = now()->startOfMinute()->toIso8601String();
        $sent = $this->onTheWay([$a], ['to_laboratory_id' => $outside->id]);
        $picked = $this->act('POST', "/transfers/{$sent['id']}/pick-up", ['carrier_name' => 'Sundarban Courier', 'carrier_person' => 'K. Driver', 'carrier_proof' => 'Receipt 77', 'at' => $minute])->assertOk();
        $picked->assertJsonPath('data.state', 'in_transit')->assertJsonPath('data.can.hand_over', true);
        $this->assertSame([null, 'Sundarban Courier'], [$this->box1($a)->holder_id, $this->box1($a)->outside_holder]);
        $this->act('POST', "/transfers/{$sent['id']}/cancel", ['reason' => 'x'])->assertConflict();
        $this->act('POST', "/transfers/{$sent['id']}/hand-over", ['outside_name' => 'Dr. Outside', 'outside_organization' => $outside->name, 'outside_proof' => 'Signed form', 'at' => $minute])->assertOk()->assertJsonPath('data.state', 'received')->assertJsonPath('data.problems', []);
        $this->assertSame([$outside->id, 'received'], [$this->box1($a)->laboratory_id, $this->sampleStatus($a)]);

        // A laboratory with people of its own receives by itself.
        [$b] = $this->bottles();
        $sent = $this->onTheWay([$b]);
        $this->act('POST', "/transfers/{$sent['id']}/hand-over", ['outside_name' => 'X', 'outside_organization' => 'Y', 'outside_proof' => 'Z'])->assertConflict();
    }

    public function test_to_a_storage_place_the_responsible_person_accepts(): void
    {
        $place = $this->shelf($this->manager);
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a], ['type' => 'storage', 'to_storage_place_id' => $place->id, 'to_laboratory_id' => null]);
        $this->assertSame($this->manager->id, $sent['to_user']['id']);
        $this->by($this->manager)->act('POST', "/transfers/{$sent['id']}/accept", [...$this->signed(), 'version' => $sent['version'], 'items' => [['container_id' => $a, 'result' => 'accepted']]])->assertOk();
        $this->assertSame([null, $place->id, 'stored'], [$this->box1($a)->holder_id, $this->box1($a)->storage_place_id, $this->sampleStatus($a)]);
    }

    public function test_the_laboratory_sends_back_and_to_another_laboratory(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->delivered([$a, $b]);
        $options = $this->ask('GET', "/transfer-options?container_id={$a}")->assertOk()->json('data');
        $this->assertContains($this->researcher->id, array_column($options['team'], 'id'));
        $this->assertSame('return', $options['types'][0]['value']);
        $back = $this->dispatch($this->prepare([$a], ['type' => 'return', 'to_user_id' => $this->researcher->id, 'to_laboratory_id' => null]))->assertOk()->json('data');
        $this->by($this->researcher)->act('POST', "/transfers/{$back['id']}/accept", [...$this->signed(), 'version' => $back['version'], 'items' => [['container_id' => $a, 'result' => 'accepted']]])->assertOk();
        $this->assertSame([null, $this->researcher->id], [$this->box1($a)->laboratory_id, $this->box1($a)->holder_id]);

        $second = $this->inLaboratory($this->another(UserRole::LabAnalyst));
        $this->by($this->analyst);
        $this->dispatch($this->prepare([$b], ['type' => 'between_laboratories', 'to_laboratory_id' => $second->id]))->assertOk();
        $this->assertSame('stored', $this->sampleStatus($a)); // one came back
    }

    public function test_a_stopped_project_sends_nothing_new_but_receives_what_is_moving(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a]);
        $draft = $this->prepare([$b]);
        $this->project->forceFill(['status' => 'on_hold'])->save();
        $this->fresh();
        $this->by($this->researcher)->dispatch($draft)->assertConflict();
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk()->assertJsonPath('data.state', 'received');
    }

    public function test_who_sees_and_changes_a_transfer(): void
    {
        [$a] = $this->bottles();
        $draft = $this->by($this->researcher)->prepare([$a], ['notes' => 'Call Karim at home']);
        $this->by($this->analyst)->ask('GET', "/transfers/{$draft['id']}")->assertNotFound(); // only once it was sent
        $sent = $this->by($this->researcher)->dispatch($draft)->assertOk()->json('data');
        $this->by($this->analyst)->ask('GET', "/transfers/{$sent['id']}")->assertOk()->assertJsonPath('data.project', null)->assertJsonPath('data.can.receive', true);
        $this->by($this->viewer)->ask('GET', "/transfers/{$sent['id']}")->assertOk()->assertJsonPath('data.notes', null)->assertJsonPath('data.internal', false);
        foreach (['send', 'accept', 'refuse', 'cancel', 'pick-up', 'hand-over', 'receive', 'scans'] as $action) {
            $body = [...$this->signed(), 'version' => $sent['version'], 'reason' => 'x', 'code' => $this->code($a)->code, 'items' => [['container_id' => $a, 'result' => 'accepted']], 'carrier_name' => 'x', 'carrier_person' => 'x', 'carrier_proof' => 'x', 'outside_name' => 'x', 'outside_organization' => 'x', 'outside_proof' => 'x'];
            $this->assertContains($this->act('POST', "/transfers/{$sent['id']}/{$action}", $body)->status(), [403, 409], $action);
        }
        $this->assertSame('sent', SampleTransfer::query()->findOrFail($sent['id'])->state->value);
        $this->act('POST', "{$this->path}/transfers", ['type' => 'laboratory', 'containers' => [['id' => $a]]])->assertForbidden();
        $this->by($this->another(UserRole::Researcher))->ask('GET', "/transfers/{$sent['id']}")->assertNotFound();
        $this->act('POST', "{$this->path}/transfers", ['type' => 'laboratory', 'containers' => [['id' => $a]]])->assertNotFound();
        $this->by($this->researcher)->ask('GET', "{$this->path}/transfers?state=sent")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_photos_belong_to_the_sender_and_receiver(): void
    {
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $photo = ['photo' => UploadedFile::fake()->image('box.jpg', 300, 200), 'caption' => 'Packed', 'request_key' => (string) Str::uuid()];
        $this->upload("/transfers/{$sent['id']}/photos", $photo)->assertCreated();
        $id = Attachment::query()->where('attachable_type', 'sample_transfer')->value('id');
        $this->ask('GET', "/transfers/{$sent['id']}/photos/{$id}/image?size=thumb")->assertOk();
        $this->ask('GET', "/transfers/{$sent['id']}")->assertJsonPath('data.photos.0.id', $id)->assertJsonPath('data.photos.0.caption', 'Packed');
        $this->by($this->viewer)->upload("/transfers/{$sent['id']}/photos", [...$photo, 'request_key' => (string) Str::uuid()])->assertForbidden();
        $this->by($this->another(UserRole::Researcher))->ask('GET', "/transfers/{$sent['id']}/photos/{$id}/image")->assertNotFound();
    }

    public function test_a_transfer_says_one_thing_to_the_open_pages(): void
    {
        $ids = $this->bottles(20);
        $draft = $this->by($this->researcher)->prepare($ids);
        $this->liveIn('custody', $this->manager, $this->analyst, $this->viewer, $stranger = $this->another(UserRole::Researcher));
        $this->dispatch($draft)->assertOk();
        // Besides, one message for the bell of those who get a notification.
        $of = fn (string $type) => array_values(array_filter($this->sent(), fn (array $m) => $m[0]['type'] === $type));
        $sent = $of('transfer');
        $this->assertSame([1, 1, 2], [count($sent), count($of('notice')), count($this->sent())]);
        [$message, $people] = $sent[0];
        $this->assertSame(['transfer', $draft['id']], [$message['type'], $message['id']]);
        $this->assertEqualsCanonicalizing([$this->manager->id, $this->analyst->id, $this->viewer->id], $people);
        $this->assertNotContains($stranger->id, $people);
        $this->assertSame(['id', 'type', 'version'], array_keys($message));

        // What was not saved is not said.
        $this->dispatch($draft)->assertConflict();
        $this->assertCount(2, $this->sent());
    }

    public function test_a_container_that_never_arrived_is_resolved_by_the_sender(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b]);
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk()->assertJsonPath('data.state', 'partly_received')->assertJsonPath('data.open', 1);
        $this->assertSame(1, CustodyProblem::query()->where('kind', 'missing')->where('sample_container_id', $b)->count());
        $this->by($this->researcher)->act('POST', "/transfers/{$sent['id']}/items/{$b}/resolve", ['what' => 'not_sent', 'reason' => 'It stayed in the office'])->assertOk()->assertJsonPath('data.state', 'partly_received')->assertJsonPath('data.open', 0);
        $this->assertSame([null, $this->researcher->id], [$this->box1($b)->open_transfer_id, $this->box1($b)->holder_id]);
    }
}
