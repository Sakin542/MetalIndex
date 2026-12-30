<?php

namespace Tests\Feature\Field;

use App\Models\FieldSyncRecord;
use App\Models\Sample;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/** Work that was collected before the person or the project changed is kept, and a Project Manager decides. */
class HeldRecordsTest extends FieldTestCase
{
    #[DataProvider('stopped')]
    public function test_offline_work_of_a_stopped_project_waits(string $status): void
    {
        $this->package()->assertOk();
        $this->setStatus($status);
        $answers = $this->sync([$item = $this->water(), $this->item('note', ['kind' => 'note', 'body' => 'Late'])])->assertOk()->json('data.results');
        $this->assertSame([['held', 'project_stopped'], ['held', 'project_stopped']], array_map(fn ($r) => [$r['status'], $r['code']], $answers));
        $this->assertSame([0, 2], [Sample::query()->count(), FieldSyncRecord::query()->where('status', 'held')->count()]);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->manager->id)->where('type', 'field_decision')->count());
        // Sent again: still one.
        $this->assertSame('held', $this->send($item)['status']);
        $this->assertSame(2, FieldSyncRecord::query()->count());
        $this->by($this->manager)->ask('GET', "/visits/{$this->visitId}/field-record")->assertOk()->assertJsonCount(2, 'data.held')->assertJsonPath('data.held.1.values.body', 'Late');
        // The project takes no field work, so it is opened again before the work is added.
        $answer = $this->ask('POST', "{$this->path}/held-records", ['ids' => FieldSyncRecord::query()->pluck('id')->all(), 'accept' => true]);
        $status === 'on_hold' ? $answer->assertOk()->assertJsonPath('data.0.status', 'held') : $answer->assertConflict();
        $this->assertSame(0, Sample::query()->count());
        $this->setStatus('active');
        $this->ask('POST', "{$this->path}/held-records", ['ids' => FieldSyncRecord::query()->pluck('id')->all(), 'accept' => true])->assertOk()->assertJsonPath('data.0.status', 'accepted');
        $this->assertSame($this->researcher->id, Sample::query()->sole()->collected_by);
        $this->assertSame('accepted', $this->by($this->researcher)->send($item)['status']);
    }

    /** @return array<string, array{string}> */
    public static function stopped(): array
    {
        return ['on hold' => ['on_hold'], 'completed' => ['completed'], 'archived' => ['archived']];
    }

    public function test_the_work_of_a_removed_member(): void
    {
        $this->package()->assertOk();
        $this->by($this->manager)->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertSuccessful();
        $this->actAs($this->researcher);
        $this->package()->assertNotFound();
        $this->assertSame(['held', 'access_lost'], array_slice(array_values(array_intersect_key($this->send($item = $this->water()), ['status' => 0, 'code' => 0])), 0, 2));
        $id = FieldSyncRecord::query()->sole()->id;
        $this->ask('POST', "{$this->path}/held-records", ['ids' => [$id], 'accept' => true])->assertNotFound();
        $this->by($this->manager)->ask('POST', "{$this->path}/held-records", ['ids' => [$id], 'accept' => true])->assertOk()->assertJsonPath('data.0.status', 'accepted');
        $sample = Sample::query()->sole();
        $this->assertSame([$this->researcher->id, $this->researcher->id], [$sample->collected_by, $sample->created_by]);
        $this->ask('POST', "{$this->path}/held-records", ['ids' => [$id], 'accept' => true])->assertConflict();
    }

    public function test_who_never_had_the_visit_is_refused_and_learns_nothing(): void
    {
        $stranger = $this->newcomer();
        $answer = $this->by($stranger)->send($this->water(), (string) Str::uuid());
        $this->assertSame(['refused', 'visit_not_found'], [$answer['status'], $answer['code']]);
        $answer = $this->by($this->viewer)->send($this->water(), (string) Str::uuid());
        $this->assertSame(['refused', 'forbidden'], [$answer['status'], $answer['code']]);
        $this->assertSame(0, FieldSyncRecord::query()->count());
    }

    public function test_a_refused_record_tells_why(): void
    {
        $this->package()->assertOk();
        $this->setStatus('on_hold');
        $this->send($item = $this->water());
        $this->setStatus('active');
        $ids = [FieldSyncRecord::query()->sole()->id];
        $this->by($this->manager)->ask('POST', "{$this->path}/held-records", ['ids' => $ids, 'accept' => false])->assertUnprocessable();
        $this->ask('POST', "{$this->path}/held-records", ['ids' => $ids, 'accept' => false, 'reason' => 'Taken twice'])->assertOk();
        $answer = $this->by($this->researcher)->send($item);
        $this->assertSame(['refused', 'not_accepted'], [$answer['status'], $answer['code']]);
        $this->assertStringContainsString('Taken twice', $answer['message']);
    }

    public function test_a_held_record_that_does_not_fit_stays_held(): void
    {
        $this->package()->assertOk();
        $this->setStatus('on_hold');
        $this->send($this->water(['sampling_site_id' => (string) Str::uuid()]));
        $this->setStatus('active');
        $this->by($this->manager)->ask('POST', "{$this->path}/held-records", ['ids' => [FieldSyncRecord::query()->sole()->id], 'accept' => true])->assertOk()->assertJsonPath('data.0.status', 'held');
        $this->assertStringContainsString('not on the server', FieldSyncRecord::query()->sole()->message);
    }
}
