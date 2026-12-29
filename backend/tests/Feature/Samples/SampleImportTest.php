<?php

namespace Tests\Feature\Samples;

use App\Jobs\BroadcastSampleChanges;
use App\Jobs\ImportSamples;
use App\Models\ActivityLog;
use App\Models\Sample;
use App\Models\SampleImport;
use App\Services\Samples\SampleFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

class SampleImportTest extends SampleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function send(string $csv, bool $preview = false, array $more = []): TestResponse
    {
        return $this->post(self::API.'/samples/import', ['project_id' => $this->project->id, 'file' => UploadedFile::fake()->createWithContent('field.csv', $csv), 'preview' => $preview ? '1' : '0', ...$more], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
    }

    private function csv(int $rows = 3, string $extra = ''): string
    {
        $lines = ['Site code,Type,Date,Time,Collector,Container,Field ID,pH'];
        foreach (range(1, $rows) as $i) {
            $lines[] = "{$this->place->site_code},GW,2026-06-14,9:30,{$this->researcher->email},HDPE bottle,B-{$i},7.2";
        }

        return implode("\n", $lines)."\n".$extra;
    }

    public function test_the_preview_checks_every_row_and_saves_nothing(): void
    {
        $bad = "NOWHERE,GW,2026-06-14,9:30,{$this->researcher->email},hdpe_bottle,X,7\n{$this->place->site_code},water,2026-06-14,9:30,nobody@example.test,hdpe_bottle,Y,7\n"
            ."{$this->place->site_code},GW,2026-07-14,9:30,{$this->researcher->email},hdpe_bottle,Z,7\n{$this->place->site_code},SO,2026-06-14,,{$this->researcher->email},,W,20\n";
        $data = $this->send($this->csv(2, $bad), true)->assertOk()->json('data');
        $this->assertSame(['ready' => 2, 'exists' => 0, 'invalid' => 4], $data['counts']);
        $problems = collect($data['rows'])->mapWithKeys(fn (array $row) => [$row['row'] => array_column($row['errors'], 'column')]);
        $this->assertSame([4 => ['Site code'], 5 => ['Collector', 'Type'], 6 => ['Time']], $problems->only([4, 5, 6])->map(fn ($c) => $c)->sortKeys()->all());
        $this->assertContains('Time', $problems[7]);
        $this->assertContains('Container', $problems[7]);
        $this->assertSame(0, Sample::query()->count() + SampleImport::query()->count());
        $this->assertSame('Field ID', $data['columns']['field_code']);
    }

    public function test_valid_rows_are_imported_and_the_same_file_twice_makes_no_second_samples(): void
    {
        $csv = $this->csv(3, "NOWHERE,GW,2026-06-14,9:30,{$this->researcher->email},hdpe_bottle,X,7\n");
        $done = $this->send($csv)->assertAccepted()->json('data');
        $this->assertSame(['completed', 4, 4, 3, 0, 1, false], [$done['status'], $done['total'], $done['processed'], $done['imported'], $done['existing'], $done['refused'], $done['open']]);
        $this->assertSame([5, 'Site code'], [$done['problems'][0]['row'], $done['problems'][0]['column']]);
        $sample = Sample::query()->with(['containers', 'readings'])->firstOrFail();
        $this->assertSame(['collected', '2026-06-14T03:30:00+00:00', 'hdpe_bottle', 7.2], [$sample->status->value, $sample->collected_at->toIso8601String(), $sample->containers[0]->type, (float) $sample->readings[0]->value]);
        $this->assertSame([0, 3], array_values(array_intersect_key($this->send($csv)->json('data'), ['imported' => 0, 'existing' => 0])));
        $this->assertSame(['ready' => 0, 'exists' => 3, 'invalid' => 1], $this->send($csv, true)->json('data.counts'));
        $this->assertSame(3, Sample::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'samples_imported')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_same_row_twice_in_one_file_is_refused(): void
    {
        $row = "{$this->place->site_code},GW,2026-06-14,9:30,{$this->researcher->email},HDPE bottle,B-1,7.2\n";
        $this->assertSame(['ready' => 1, 'exists' => 0, 'invalid' => 1], $this->send($this->csv(1, $row), true)->json('data.counts'));
        $this->assertSame([1, 1], array_values(array_intersect_key($this->send($this->csv(1, $row))->json('data'), ['imported' => 0, 'existing' => 0])));
    }

    public function test_the_preview_of_many_rows_asks_the_database_as_often_as_of_two(): void
    {
        $asked = function (int $rows): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->send($this->csv($rows), true)->assertOk()->assertJsonPath('data.counts.ready', $rows);

            return count(DB::getQueryLog());
        };
        $asked(2);
        $this->assertSame($asked(2), $asked(20));
    }

    public function test_the_preview_warns_about_field_ids_that_are_in_use(): void
    {
        $this->send($this->csv(1))->assertAccepted();
        $other = str_replace('9:30', '10:30', $this->csv(2));
        $rows = $this->send($other, true)->json('data.rows');
        $this->assertStringContainsString('The field ID B-1 is already used by', implode(' ', $rows[0]['warnings']));
        $this->assertStringNotContainsString('already used', implode(' ', $rows[1]['warnings']));
    }

    /** MySQL gives the keys of a JSON column back in its own order. */
    public function test_a_row_is_recognised_whatever_the_order_of_the_matched_columns(): void
    {
        $this->send($this->csv(2))->assertAccepted();
        $columns = $this->send($this->csv(2), true)->json('data.columns');
        $this->send($this->csv(2), true, ['columns' => array_reverse($columns)])->assertOk()->assertJsonPath('data.counts.exists', 2);
    }

    public function test_columns_can_be_matched_by_hand(): void
    {
        $csv = "Punkt,Art\n{$this->place->site_code},GW\n";
        $this->send($csv, true)->assertOk()->assertJsonPath('data.counts', null)->assertJsonPath('data.header', ['Punkt', 'Art']);
        $this->send($csv)->assertUnprocessable()->assertJsonValidationErrorFor('columns');
        $this->send("Punkt,Art,S\n{$this->place->site_code},GW,planned\n", true, ['columns' => ['site_code' => 'Punkt', 'sample_type' => 'Art', 'status' => 'S']])->assertOk()->assertJsonPath('data.counts.ready', 1);
        $this->send($csv, true, ['columns' => ['site_code' => 'Nothing', 'sample_type' => 'Art']])->assertUnprocessable();
    }

    public function test_a_row_that_fails_leaves_nothing_behind(): void
    {
        $this->rule(['containers' => ['glass_jar']]);
        $data = $this->send($this->csv(2))->assertAccepted()->json('data');
        $this->assertSame([0, 2], [$data['imported'], $data['refused']]);
        $this->assertSame(0, Sample::query()->withTrashed()->count());
        $this->assertSame('Container', $this->send($this->csv(1), true)->json('data.rows.0.errors.0.column'));
    }

    public function test_an_import_is_one_event_and_a_long_one_runs_in_the_queue(): void
    {
        Queue::fake();
        $this->send($this->csv(20))->assertAccepted();
        Queue::assertPushed(BroadcastSampleChanges::class, 1);
        Queue::assertPushed(BroadcastSampleChanges::class, fn (BroadcastSampleChanges $job) => $job->sampleId === null && $job->type === 'bulk');
        Queue::assertNotPushed(ImportSamples::class);

        Queue::fake();
        $long = str_replace('B-', 'C-', $this->csv(SampleFiles::AT_ONCE + 60));
        $waiting = $this->send($long)->assertAccepted()->assertJsonPath('data.status', 'queued')->json('data');
        Queue::assertPushed(ImportSamples::class, 1);
        $this->send($this->csv(1))->assertConflict();
        app(SampleFiles::class)->run(SampleImport::query()->findOrFail($waiting['id']));
        Queue::assertPushed(BroadcastSampleChanges::class, 1);
        $this->ask('GET', "/samples/imports/{$waiting['id']}")->assertOk()->assertJsonPath('data.imported', 260)->assertJsonPath('data.status', 'completed');
    }

    /** The queue gives a job to a second worker after 90 seconds, so a long file is read in several jobs. */
    public function test_a_long_import_goes_on_in_the_next_job(): void
    {
        Queue::fake();
        $id = $this->send($this->csv(201))->json('data.id');
        $import = SampleImport::query()->findOrFail($id);
        app(SampleFiles::class)->run($import, 0);
        $import->refresh();
        $this->assertSame(['queued', 50, 50], [$import->status, $import->processed, $import->imported]);
        Queue::assertPushed(ImportSamples::class, 2);
        Queue::assertNotPushed(BroadcastSampleChanges::class);

        foreach (range(1, 4) as $ignored) {
            app(SampleFiles::class)->run($import->refresh(), 0);
        }
        $import->refresh();
        $this->assertSame(['completed', 201, 201, 0], [$import->status, $import->processed, $import->imported, $import->existing + $import->refused]);
        $this->assertSame(201, Sample::query()->count());
        Queue::assertPushed(ImportSamples::class, 5);
        Queue::assertPushed(BroadcastSampleChanges::class, 1);
        $this->assertSame(1, ActivityLog::query()->where('action', 'samples_imported')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_import_whose_worker_stopped_is_marked_as_failed(): void
    {
        Queue::fake();
        $import = SampleImport::query()->findOrFail($this->send($this->csv(201))->json('data.id'));
        app(SampleFiles::class)->run($import, 0);
        Queue::fake();
        $import->update(['status' => 'running']);
        (new ImportSamples($import->id))->failed();
        $this->assertSame('failed', $import->refresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertPushed(BroadcastSampleChanges::class, 1); // the 50 that were saved
    }

    public function test_only_the_person_who_started_it_can_cancel(): void
    {
        Queue::fake();
        $id = $this->send($this->csv(SampleFiles::AT_ONCE + 1))->json('data.id');
        $this->by($this->researcher)->ask('DELETE', "/samples/imports/{$id}")->assertForbidden();
        $this->by($this->newcomer())->ask('GET', "/samples/imports/{$id}")->assertNotFound();
        $this->by($this->manager)->ask('DELETE', "/samples/imports/{$id}")->assertOk()->assertJsonPath('data.status', 'cancelled');
        app(SampleFiles::class)->run(SampleImport::query()->findOrFail($id));
        $this->assertSame(0, Sample::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->ask('DELETE', "/samples/imports/{$id}")->assertConflict();
    }

    public function test_who_may_not_create_samples_may_not_import_them(): void
    {
        $this->by($this->viewer)->send($this->csv(1))->assertForbidden();
        $this->by($this->newcomer())->send($this->csv(1))->assertNotFound();
        $this->get(self::API.'/samples/import-template', ['X-Organization-Id' => $this->org->id])->assertOk();
    }

    public function test_an_export_can_be_imported_again(): void
    {
        $this->add(['weather' => '-windy', 'qc_kind' => 'trip_blank', 'details' => ['purged' => true, 'purge_minutes' => 5], 'readings' => [['parameter' => 'temperature', 'value' => 25.5, 'unit' => '°C']]]);
        $csv = $this->get(self::API.'/samples/export', ['X-Organization-Id' => $this->org->id])->streamedContent();
        $this->assertSame([], $this->send($csv, true)->assertOk()->json('data.rows.0.errors'));
        $this->assertSame(1, $this->send($csv)->json('data.imported'));
        [$old, $new] = Sample::query()->with('readings')->orderBy('id')->get()->all();
        foreach (['weather', 'qc_kind', 'type_details', 'collected_by'] as $field) {
            $this->assertEquals($old->{$field}, $new->{$field}, $field);
        }
        $this->assertEquals(25.5, $new->readings[0]->value);
    }
}
