<?php

namespace Tests\Feature\Tracking;

use App\Enums\SampleStatus;
use App\Models\ActivityLog;
use App\Models\Sample;

class TimelineTest extends TrackingTestCase
{
    public function test_it_combines_what_is_written_down_elsewhere(): void
    {
        [$a, $b] = $this->bottles(2);
        $sample = $this->box1($a)->sample;
        $url = "/samples/{$sample->id}/timeline";
        $this->by($this->researcher)->custody($a, 'taken');
        $this->travel(30)->hours();
        $this->custody($a, 'stored', ['location' => 'Fridge']);
        $data = $this->ask('GET', $url)->assertOk()->assertJsonPath('meta.timezone', 'Asia/Dhaka')->json();
        $entries = collect($data['data']['entries']);
        $this->assertEqualsCanonicalizing(['created', 'collected', 'status', 'label', 'custody'], $entries->pluck('kind')->unique()->values()->all());
        $this->assertSame($entries->pluck('at')->sortDesc()->values()->all(), $entries->pluck('at')->all());
        $this->assertSame($entries->count(), $entries->pluck('key')->unique()->count());
        $this->assertSame(30 * 3600, $entries->firstWhere('title', 'Placed in storage')['gap_seconds']);
        $this->assertSame([2], collect($this->ask('GET', "{$url}?container_id={$b}")->json('data.entries'))->pluck('container')->unique()->all());
        $this->ask('GET', "{$url}?kinds[]=custody&limit=1")->assertJsonCount(1, 'data.entries')->assertJsonPath('meta.total', 4);
        $this->by($this->viewer)->ask('GET', $url)->assertOk()->assertJsonPath('meta.can_export', false);
        $this->by($this->newcomer())->ask('GET', $url)->assertNotFound();
    }

    public function test_the_board_and_the_timeline_agree_where_a_gap_counts(): void
    {
        $sample = $this->box1($this->bottles()[0])->sample;
        $this->travel(30)->hours();
        foreach (SampleStatus::cases() as $status) {
            $sample->forceFill(['status' => $status])->saveQuietly();
            $gaps = $this->ask('GET', "/projects/{$sample->project_id}/tracking-board")->assertOk()->json('data.counts.gaps');
            $hours = $this->ask('GET', "/samples/{$sample->id}/timeline")->assertOk()->json('meta.gap_hours');
            $this->assertSame($gaps === 1 ? 24 : null, $hours, $status->value);
        }
        $this->assertSame(0, $gaps);
    }

    public function test_the_export(): void
    {
        $id = $this->bottles()[0];
        $this->by($this->researcher)->custody($id, 'taken', ['note' => '=1+1']);
        $this->actAs($this->manager);
        $url = "/samples/{$this->box1($id)->sample_id}/timeline/export";
        $csv = $this->ask('GET', "{$url}?format=csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('Taken into custody', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString('Asia/Dhaka', $csv);
        $this->assertStringStartsWith('%PDF', $this->ask('GET', "{$url}?format=pdf")->assertOk()->getContent());
        $this->assertSame(2, ActivityLog::query()->where('action', 'timeline_exported')->count());
        $this->by($this->researcher)->ask('GET', "{$url}?format=csv")->assertForbidden();
    }

    public function test_the_laboratory_status_follows_the_status_of_the_sample(): void
    {
        $map = ['planned' => 'not_sent', 'collected' => 'not_sent', 'stored' => 'not_sent', 'sent_to_laboratory' => 'in_transit', 'received' => 'received', 'in_analysis' => 'in_analysis', 'completed' => 'completed', 'rejected' => 'rejected', 'disposed' => 'disposed', 'lost' => null, 'damaged' => null, 'cancelled' => null];
        foreach ($map as $status => $expected) {
            $id = $this->add()['id'];
            Sample::query()->whereKey($id)->toBase()->update(['status' => $status]);
            $this->ask('GET', "/samples/{$id}")->assertJsonPath('data.laboratory_status', $expected);
        }
        $this->ask('GET', '/samples?laboratory=not_sent')->assertJsonPath('meta.total', 3);
        $this->ask('GET', '/samples/summary')->assertJsonPath('data.by_laboratory', ['not_sent' => 3, 'in_transit' => 1, 'received' => 1, 'in_analysis' => 1, 'completed' => 1, 'rejected' => 1, 'disposed' => 1]);
    }

    public function test_the_board(): void
    {
        [$a, $b, $c] = $this->bottles(3);
        $this->by($this->researcher)->custody($a, 'taken', ['location' => 'Car']);
        $this->custody($b, 'stored', ['location' => 'Fridge']);
        $this->custody($b, 'checked', ['condition' => 'leaking', 'note' => 'Cap']);
        $board = fn (string $query = '') => $this->ask('GET', "{$this->path}/tracking-board{$query}")->assertOk();
        $board()->assertJsonPath('data.counts', ['containers' => 3, 'held' => 3, 'untracked' => 0, 'gaps' => 1, 'holding' => 0, 'problems' => 1])->assertJsonPath('data.events.0.type', 'checked');
        $board("?holder={$this->researcher->id}")->assertJsonPath('data.counts.containers', 3);
        $board('?location=Fridge')->assertJsonPath('data.counts.containers', 1);
        $this->travel(25)->hours();
        $board()->assertJsonPath('data.counts.gaps', 2); // not the one in the fridge
        $this->org->settings()->updateOrCreate(['key' => 'custody_gap_hours'], ['value' => 100]);
        \Illuminate\Support\Facades\Cache::flush();
        $board()->assertJsonPath('data.counts.gaps', 0)->assertJsonPath('data.gap_hours', 100);
        $this->ask('GET', "{$this->path}/containers?only=problems")->assertJsonPath('data.0.id', $b)->assertJsonPath('meta.total', 1);
        $this->ask('GET', "{$this->path}/tracking-options")->assertOk()->assertJsonPath('data.locations', ['Car', 'Fridge'])->assertJsonPath('data.can.preprint', false);
        $this->by($this->newcomer())->ask('GET', "{$this->path}/tracking-board")->assertNotFound();
    }
}
