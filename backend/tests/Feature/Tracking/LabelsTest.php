<?php

namespace Tests\Feature\Tracking;

use App\Jobs\MakeLabels;
use App\Models\ActivityLog;
use App\Models\LabelBatch;
use App\Models\TrackingCode;
use App\Services\Tracking\Labels;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Files with labels. What is drawn on them is tested in labels/tests. */
class LabelsTest extends TrackingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_file_is_made_and_counted(): void
    {
        $ids = $this->bottles(2);
        $batch = $this->by($this->researcher)->labels(['container_ids' => $ids, 'symbols' => 'both', 'size' => 'bottle', 'fields' => ['container', 'type', 'date', 'preservation']])->assertAccepted()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.total', 2)->assertJsonPath('data.created_by', $this->researcher->name)->json('data.id');
        $this->assertStringStartsWith('%PDF', $this->ask('GET', "/label-batches/{$batch}/file")->assertOk()->streamedContent());
        $this->assertSame(1, $this->code($ids[0])->prints);
        $this->ask('POST', "/label-batches/{$batch}/reprint", ['request_key' => (string) Str::uuid()])->assertAccepted()->assertJsonPath('data.reprint_of_id', $batch);
        $this->assertSame(2, $this->code($ids[0])->prints);
        $this->ask('GET', "{$this->path}/labels")->assertOk()->assertJsonPath('data.1.reprints', 1);
        $this->assertSame(['labels_created', 'labels_reprinted'], ActivityLog::query()->where('action', 'like', 'labels_%')->orderBy('id')->pluck('action')->all());
        $kinds = array_column($this->ask('GET', "/samples/{$this->box1($ids[0])->sample_id}/timeline?kinds[]=label")->json('data.entries'), 'title');
        $this->assertContains('Label PDF created again', $kinds);
    }

    public function test_sending_twice_makes_one_file(): void
    {
        $values = ['container_ids' => $this->bottles(), 'request_key' => (string) Str::uuid()];
        $this->assertSame($this->labels($values)->json('data.id'), $this->labels($values)->json('data.id'));
        $this->assertSame(1, LabelBatch::query()->count());
    }

    public function test_many_labels_run_in_the_queue_and_tell_how_far_they_are(): void
    {
        $this->preprint(Labels::AT_ONCE)->assertJsonPath('data.status', 'completed');
        Queue::fake([MakeLabels::class]);
        $this->live($this->manager);
        $id = $this->preprint(Labels::AT_ONCE + 1, ['size' => 'a4', 'start' => 20])->assertAccepted()->assertJsonPath('data.status', 'queued')->json('data.id');
        $this->ask('GET', "/label-batches/{$id}/file")->assertNotFound();
        $job = new MakeLabels($id);
        $job->handle(app(Labels::class));
        $job->handle(app(Labels::class)); // handed out twice
        $this->ask('GET', "/label-batches/{$id}")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.processed', Labels::AT_ONCE + 1);
        $this->assertSame(1, (int) TrackingCode::query()->where('label_batch_id', $id)->max('prints'));
        $versions = collect($this->sent())->pluck('0')->where('type', 'label')->where('id', $id)->pluck('version')->all();
        $this->assertGreaterThan(5, count($versions));
        $this->assertSame(collect($versions)->sort()->values()->all(), $versions);
    }

    public function test_a_file_that_cannot_be_made_says_so(): void
    {
        config(['spatial.python' => 'C:/nothing/python.exe']);
        $this->labels(['container_ids' => $this->bottles()])->assertAccepted()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.has_file', false);
        $this->assertSame(0, TrackingCode::query()->max('prints'));
    }

    public function test_warnings_come_before_printing(): void
    {
        $id = $this->bottles()[0];
        $check = fn (array $values) => array_column($this->ask('POST', "{$this->path}/labels/check", ['container_ids' => [$id], 'size' => 'bottle', 'symbols' => 'both', 'fields' => ['container'], ...$values])->assertOk()->json('data.warnings'), 'code');
        $this->assertSame(['address_local', 'address_not_https'], $check([]));
        config(['metalindex.frontend_url' => 'https://app.example.org']);
        $this->assertSame([], $check([]));
        $this->assertContains('barcode_small', $check(['size' => 'custom', 'width' => 25, 'height' => 40]));
        $this->ask('POST', "{$this->path}/labels/check", ['container_ids' => [$id], 'size' => 'a4', 'symbols' => 'qr', 'fields' => [], 'start' => 21])->assertJsonPath('data.pages', 1)->assertJsonPath('data.per_sheet', 21);
        // Pre-printed labels have no container to choose.
        $this->ask('POST', "{$this->path}/labels/check", ['count' => 22, 'size' => 'a4', 'symbols' => 'both', 'fields' => []])->assertJsonPath('data.count', 22)->assertJsonPath('data.pages', 2);
        $this->labels(['container_ids' => [$id], 'size' => 'custom', 'width' => 19, 'height' => 10])->assertUnprocessable();
        $this->labels([])->assertUnprocessable();
    }

    public function test_labels_of_a_whole_visit(): void
    {
        $visit = $this->visits($this->approved())[0]['id'];
        $this->bottles(2, ['sampling_visit_id' => $visit, 'sample_type' => 'soil', 'depth_top' => 0, 'depth_bottom' => 10, 'depth_unit' => 'cm']);
        $this->bottles();
        $this->labels(['sampling_visit_id' => $visit])->assertAccepted()->assertJsonPath('data.total', 2);
    }

    public function test_an_analyst_only_prints_again(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->labels(['container_ids' => [$a]])->assertAccepted();
        $this->atLaboratory($a);
        $this->by($this->analyst)->labels(['container_ids' => [$b]])->assertForbidden();
        $this->labels(['container_ids' => [$a]])->assertAccepted();
        $this->preprint(1)->assertForbidden();
        $this->by($this->viewer)->labels(['container_ids' => [$a]])->assertForbidden();
        $this->by($this->researcher)->preprint(1)->assertForbidden();
    }

    public function test_a_file_with_a_sample_that_an_analyst_does_not_see_is_not_shown(): void
    {
        $batch = $this->labels(['container_ids' => $this->bottles()])->json('data.id');
        $this->by($this->analyst)->ask('GET', "/label-batches/{$batch}/file")->assertNotFound();
        $this->by($this->newcomer())->ask('GET', "/label-batches/{$batch}")->assertNotFound();
        $this->by($this->researcher)->ask('GET', "/label-batches/{$batch}")->assertOk();
    }
}
