<?php

namespace Tests\Feature\Tracking;

use App\Models\TrackingCode;
use App\Support\Tracking\CodeFormat;
use Illuminate\Support\Str;

/** What open pages are told about custody, codes, labels and lists, and who is told. */
class TrackingLiveTest extends TrackingTestCase
{
    public function test_an_entry_is_one_message_without_private_data(): void
    {
        $id = $this->bottles()[0];
        $this->live($this->manager, $this->viewer);
        $event = $this->custody($id, 'taken', ['location' => 'Secret place', 'note' => 'Secret'])->json('data.event.id');
        $this->assertSame([[['id' => $this->box1($id)->sample_id, 'type' => 'custody', 'version' => $event], [$this->manager->id, $this->viewer->id]]], $this->sent());
    }

    public function test_a_refused_entry_sends_nothing(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken');
        $this->live($this->manager);
        $this->by($this->manager)->custody($id, 'taken')->assertConflict();
        $this->custody($id, 'taken', ['holder_seen' => $this->researcher->id])->assertUnprocessable();
        $this->ask('POST', "/containers/{$id}/codes", ['code' => CodeFormat::make()])->assertUnprocessable();
        $this->assertSame([], $this->sent());
    }

    public function test_a_batch_of_100_is_one_message(): void
    {
        $ids = [...array_merge(...array_map(fn () => $this->bottles(20), range(1, 5)))];
        $this->live($this->manager);
        $this->ask('POST', '/custody-events/batch', ['type' => 'taken', 'request_key' => (string) Str::uuid(), 'items' => array_map(fn (int $id) => ['container_id' => $id], $ids)])->assertJsonPath('meta.done', 100);
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertNull($sent[0][0]['id']);
        $this->assertSame('custody', $sent[0][0]['type']);
    }

    public function test_the_previous_holder_and_the_managers_hear_of_their_notification(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken');
        $this->live($this->manager, $this->researcher, $this->viewer);
        $this->by($this->manager)->custody($id, 'taken', ['holder_seen' => $this->researcher->id, 'note' => 'x'])->assertCreated();
        $notice = collect($this->sent())->first(fn (array $m) => $m[0]['type'] === 'notice');
        $this->assertSame([$this->researcher->id], $notice[1]);
    }

    public function test_strangers_analysts_and_removed_members_hear_nothing(): void
    {
        $id = $this->bottles()[0];
        $this->live($this->manager, $this->researcher, $this->analyst, $stranger = $this->newcomer());
        $this->by($this->manager)->custody($id, 'taken')->assertCreated();
        $this->assertSame([$this->manager->id, $this->researcher->id], $this->sent()[0][1]);
        $this->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertSuccessful();
        $this->live($this->manager, $this->researcher, $stranger);
        $this->custody($id, 'checked')->assertCreated();
        $this->assertSame([$this->manager->id], $this->sent()[0][1]);
    }

    public function test_versions_only_go_up(): void
    {
        $id = $this->bottles()[0];
        $this->live($this->manager);
        $this->custody($id, 'taken');
        $this->custody($id, 'checked');
        $code = $this->code($id);
        $this->ask('POST', "/codes/{$code->id}/replace", ['reason' => 'Lost'])->assertOk();
        $list = $this->ask('POST', "{$this->path}/check-lists", ['kind' => 'check', 'name' => 'Fridge', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->ask('POST', "/check-lists/{$list}/scans", ['code' => $this->code($id)->code])->assertOk();
        $this->ask('POST', "/check-lists/{$list}/close")->assertOk();
        foreach (collect($this->sent())->pluck('0')->groupBy('type') as $type => $messages) {
            $this->assertSame($messages->pluck('version')->sort()->values()->all(), $messages->pluck('version')->all(), $type);
        }
        $this->assertSame([1, 2, 3], collect($this->sent())->pluck('0')->where('type', 'list')->pluck('version')->all());
        $text = (string) json_encode($this->sent());
        TrackingCode::query()->pluck('code')->each(fn (string $c) => $this->assertStringNotContainsString($c, $text));
    }
}
