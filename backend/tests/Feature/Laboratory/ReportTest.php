<?php

namespace Tests\Feature\Laboratory;

use App\Models\LaboratoryReport;
use App\Models\LaboratoryReportItem;
use App\Services\Laboratory\LaboratoryReports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Reports of a laboratory as documents: upload, review, questions and corrections. */
class ReportTest extends LaboratoryTestCase
{
    /** By the analyst, with its PDF. @param  list<int>  $containers  @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function report(array $containers = [], array $values = [], string $text = 'one'): array
    {
        static $n = 0;
        $data = $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => 'R-'.++$n, 'customer' => 'Water board', 'container_ids' => $containers, ...$values])->assertCreated()->json('data');

        return $this->upload("/laboratory-reports/{$data['id']}/file", ['file' => self::pdf('report.pdf', $text)])->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $report  @param  array<string, mixed>  $values */
    private function does(string $action, array $report, array $values = [])
    {
        return $this->act('POST', "/laboratory-reports/{$report['id']}/{$action}", ['version' => LaboratoryReport::query()->findOrFail($report['id'])->version, ...$values]);
    }

    /** @param  array<string, mixed>  $report  @param  array<string, string>  $answers */
    private function checked(array $report, array $answers = []): void
    {
        foreach (array_keys(LaboratoryReports::ITEMS) as $item) {
            $this->ask('PUT', "/laboratory-reports/{$report['id']}/checks", ['item' => $item, 'answer' => $answers[$item] ?? 'present'])->assertOk();
        }
    }

    /** @param  array<string, mixed>  $report  @return list<string> */
    private function kinds(array $report): array
    {
        return array_values(array_unique(array_column($this->ask('GET', "/laboratory-reports/{$report['id']}")->assertOk()->json('data.findings'), 'kind')));
    }

    public function test_from_the_upload_to_the_acceptance(): void
    {
        $method = $this->approvedMethod();
        $this->rule(['sample_type' => 'groundwater', 'holding_hours' => 480, 'heavy_metal_id' => null]);
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $draft = $this->report([$a], ['customer' => null, 'metal_ids' => [$this->id('Pb')], 'method_version_ids' => [$method['versions'][0]['id']], 'received_on' => '2026-06-14', 'analysed_from' => '2026-06-14', 'analysed_until' => '2026-06-14', 'issued_on' => '2026-06-14', 'authorized_by' => 'Q. Person']);
        $this->assertSame([hash('sha256', "%PDF-1.4\n% one\n%%EOF"), 'draft', true], [$draft['file']['sha256'], $draft['state'], $draft['has_project']]);
        $this->assertNull($draft['project']); // the analyst is not in the project
        $this->by($this->manager)->ask('GET', "/laboratory-reports/{$draft['id']}")->assertNotFound(); // a draft is known to the laboratory only
        $this->by($this->analyst)->does('submit', $draft)->assertOk()->assertJsonPath('data.state', 'received')->assertJsonPath('data.accreditation.0.state', 'not_checked');
        $this->assertSame(1, $this->manager->notifications()->where('type', 'laboratory_report')->count());
        $this->ask('PUT', "/laboratory-reports/{$draft['id']}", ['number' => 'X', 'version' => 1])->assertConflict();
        $this->upload("/laboratory-reports/{$draft['id']}/file", ['file' => self::pdf(text: 'two')])->assertConflict()->assertJsonPath('code', 'report_locked');
        $this->does('accept', $draft)->assertForbidden();

        $this->by($this->manager);
        $this->assertSame([], $this->kinds($draft));
        $this->does('review', $draft)->assertOk();
        $this->does('accept', $draft)->assertConflict()->assertJsonPath('code', 'check_incomplete');
        $this->checked($draft, ['external' => 'not_applicable', 'sampling' => 'missing']);
        $this->does('accept', $draft)->assertConflict()->assertJsonPath('code', 'open_questions');
        $this->does('accept', $draft, ['confirmed' => true])->assertOk()->assertJsonPath('data.state', 'accepted')->assertJsonPath('data.decided_by', $this->manager->name)->assertJsonPath('data.project.name', 'River study');
        $this->assertSame("%PDF-1.4\n% one\n%%EOF", $this->ask('GET', "/laboratory-reports/{$draft['id']}/file")->assertOk()->streamedContent());
        $this->assertDatabaseHas('activity_logs', ['action' => 'laboratory_report_opened', 'user_id' => $this->manager->id]);
    }

    public function test_every_change_of_state_that_is_not_allowed_is_refused(): void
    {
        $report = $this->report();
        $allowed = ['submit' => ['draft'], 'review' => ['received', 'questioned'], 'accept' => ['in_review'], 'question' => ['in_review', 'accepted', 'questioned'], 'answer' => ['in_review', 'questioned'], 'withdraw' => ['draft', 'received', 'in_review', 'questioned', 'accepted'], 'replace' => ['received', 'in_review', 'questioned', 'accepted']];
        foreach (['draft', 'received', 'in_review', 'accepted', 'questioned', 'replaced', 'withdrawn'] as $state) {
            $this->by($this->quality);
            LaboratoryReport::query()->whereKey($report['id'])->toBase()->update(['state' => 'in_review']);
            $this->checked($report);
            foreach ($allowed as $action => $from) {
                LaboratoryReport::query()->where('replaces_id', $report['id'])->toBase()->update(['replaces_id' => null]);
                LaboratoryReport::query()->whereKey($report['id'])->toBase()->update(['state' => $state, 'version' => 5, 'decided_by' => null]);
                $this->by(in_array($action, ['submit', 'replace'], true) ? $this->head : $this->quality);
                $answer = $this->does($action, $report, ['reason' => 'x', 'text' => 'x', 'confirmed' => true, 'number' => "N-{$state}-{$action}"]);
                $this->assertSame(in_array($state, $from, true), $answer->isSuccessful(), "{$action} from {$state}: {$answer->getContent()}");
                $answer->isSuccessful() || $this->assertSame(409, $answer->status(), "{$action} from {$state}");
            }
        }
    }

    public function test_the_number_is_used_once_in_a_laboratory_and_a_draft_twice_is_one(): void
    {
        $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => 'A-1'], $key = self::key())->assertCreated();
        $this->act('POST', $this->lab('/reports'), ['number' => 'A-1'], $key)->assertCreated();
        $this->assertSame(1, LaboratoryReport::query()->count());
        $this->act('POST', $this->lab('/reports'), ['number' => 'A-1'])->assertUnprocessable()->assertJsonValidationErrors('number');
        $other = $this->inLaboratory($analyst = $this->another(\App\Enums\UserRole::LabAnalyst));
        $this->fresh();
        $this->by($analyst)->act('POST', "/laboratories/{$other->id}/reports", ['number' => 'A-1'])->assertCreated();
    }

    public function test_nobody_accepts_their_own_upload(): void
    {
        $id = $this->by($this->head)->act('POST', $this->lab('/reports'), ['number' => 'H-1', 'customer' => 'x'])->json('data');
        $this->upload("/laboratory-reports/{$id['id']}/file", ['file' => self::pdf()])->assertOk();
        $this->does('submit', $id)->assertOk();
        $this->does('review', $id)->assertOk();
        $this->checked($id);
        $this->does('accept', $id, ['confirmed' => true])->assertForbidden()->assertJsonPath('code', 'own_report');
        $this->by($this->quality)->does('accept', $id, ['confirmed' => true])->assertOk();
        // Pressed twice, and a second person who still has the old page open.
        $this->act('POST', "/laboratory-reports/{$id['id']}/accept", ['version' => 1])->assertOk();
        $this->by($this->boss)->act('POST', "/laboratory-reports/{$id['id']}/accept", ['version' => 1, 'confirmed' => true])->assertConflict();
        $this->assertSame(1, \App\Models\LaboratoryStateChange::query()->where('to_state', 'accepted')->count());
    }

    public function test_what_does_not_fit_the_custody_is_asked_and_never_refused(): void
    {
        $method = $this->approvedMethod(['Cd']);
        $this->rule(['sample_type' => 'groundwater', 'holding_hours' => 1, 'heavy_metal_id' => null]);
        [[$a], [$b], [$away]] = [$this->bottles(), $this->bottles(), $this->bottles()];
        $this->delivered([$a, $b]);
        $this->travel(2)->days();
        $report = $this->report([$a], ['metal_ids' => [$this->id('Pb')], 'method_version_ids' => [$method['versions'][0]['id']], 'received_on' => '2026-06-12', 'analysed_from' => '2026-06-13', 'analysed_until' => '2026-06-15']);
        $this->assertEqualsCanonicalizing(['before_receipt', 'other_receipt', 'holding_over', 'method_not_listed', 'missing'], $this->kinds($report));
        $this->does('submit', $report)->assertOk();

        // The head of the laboratory does not see the project: a container that was never sent here is not for them.
        $this->by($this->head)->act('POST', $this->lab('/reports'), ['number' => 'F-1', 'container_ids' => [$away]])->assertUnprocessable()->assertJsonValidationErrors('container_ids');
        $foreign = $this->by($this->boss)->act('POST', $this->lab('/reports'), ['number' => 'F-2', 'container_ids' => [$away]])->assertCreated()->json('data');
        $this->assertSame(['no_date', 'not_sent'], $this->kinds($foreign));
        $this->assertSame(['no_samples', 'no_date', 'same_file'], $this->kinds($this->report()));
    }

    public function test_chromium_vi_without_a_holding_time_is_said_to_be_not_set(): void
    {
        $this->rule(['sample_type' => 'groundwater', 'holding_hours' => 480, 'heavy_metal_id' => null]);
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $report = $this->report([$a], ['metal_ids' => [$this->id('CrVI')], 'analysed_from' => '2026-06-14']);
        $this->assertContains('holding_not_set', $this->kinds($report));
        $this->assertNotContains('holding_over', $this->kinds($report));
    }

    public function test_a_correction_is_a_new_report_and_both_stay(): void
    {
        $old = $this->report();
        $this->does('submit', $old)->assertOk();
        $new = $this->does('replace', $old, ['number' => 'COR-1', 'reason' => 'Wrong unit'])->assertCreated()->assertJsonPath('data.replaces.number', $old['number'])->assertJsonPath('data.file', null)->json('data');
        $this->does('replace', $old, ['number' => 'COR-2', 'reason' => 'x'])->assertConflict()->assertJsonPath('code', 'draft_exists');
        $this->ask('GET', "/laboratory-reports/{$old['id']}")->assertJsonPath('data.state', 'received')->assertJsonPath('data.replaced_by', null);
        $this->does('submit', $new)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload("/laboratory-reports/{$new['id']}/file", ['file' => self::pdf(text: 'corrected')])->assertOk();
        $this->does('submit', $new)->assertOk();
        $this->ask('GET', "/laboratory-reports/{$old['id']}")->assertJsonPath('data.state', 'replaced')->assertJsonPath('data.replaced_by.number', 'COR-1')->assertJsonPath('data.file.sha256', $old['file']['sha256']);
        $this->assertStringContainsString('one', $this->ask('GET', "/laboratory-reports/{$old['id']}/file")->assertOk()->streamedContent());
        $this->assertStringContainsString('corrected', $this->ask('GET', "/laboratory-reports/{$new['id']}/file")->assertOk()->streamedContent());
    }

    public function test_questions_and_answers_stay_with_the_report(): void
    {
        $r = $this->report();
        $this->does('submit', $r)->assertOk();
        $this->by($this->quality)->does('review', $r)->assertOk();
        $this->act('POST', "/laboratory-reports/{$r['id']}/question", ['text' => 'Which unit?'], $key = self::key())->assertOk()->assertJsonPath('data.state', 'questioned');
        $this->act('POST', "/laboratory-reports/{$r['id']}/question", ['text' => 'Which unit?'], $key)->assertOk()->assertJsonCount(1, 'data.messages');
        $this->assertSame(1, $this->analyst->notifications()->where('type', 'laboratory_report')->count());
        $this->by($this->analyst)->does('answer', $r, ['text' => 'mg/L'])->assertOk()->assertJsonPath('data.messages.1.text', 'mg/L');
        $this->by($this->reader)->does('answer', $r, ['text' => 'x'])->assertForbidden();
    }

    public function test_a_file_that_was_changed_on_the_disk_is_not_opened(): void
    {
        $r = $this->report();
        Storage::disk('local')->put(LaboratoryReport::query()->findOrFail($r['id'])->file_path, '%PDF-1.4 other');
        $this->ask('GET', "/laboratory-reports/{$r['id']}/file")->assertConflict()->assertJsonPath('code', 'file_changed');
    }

    public function test_only_a_real_pdf_of_the_right_size_is_taken(): void
    {
        $r = $this->report();
        foreach ([UploadedFile::fake()->createWithContent('a.pdf', '<html><script>x</script></html>'), UploadedFile::fake()->image('a.png'), UploadedFile::fake()->createWithContent('a.exe', "%PDF-1.4\n"), UploadedFile::fake()->create('a.pdf', 20481, 'application/pdf')] as $file) {
            $this->upload("/laboratory-reports/{$r['id']}/file", ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        config(['metalindex.uploads.clamav' => 'tcp://127.0.0.1:1']);
        $this->upload("/laboratory-reports/{$r['id']}/file", ['file' => self::pdf(text: 'new')])->assertStatus(503)->assertJsonPath('code', 'scanner_unavailable');
        $this->assertSame($r['file']['sha256'], LaboratoryReport::query()->findOrFail($r['id'])->sha256);
    }

    public function test_the_list_is_exported_without_formulas(): void
    {
        $this->report([], ['customer' => '=1+1']);
        $csv = $this->ask('GET', '/laboratory-reports/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertDatabaseHas('activity_logs', ['action' => 'laboratory_reports_exported']);
    }

    /** STEP 22 links each result to these. */
    public function test_a_report_names_sample_container_and_transfer(): void
    {
        [$a] = $this->bottles();
        $transfer = $this->delivered([$a]);
        $this->report([$a]);
        $item = LaboratoryReportItem::query()->sole();
        $this->assertSame([$a, $this->box1($a)->sample_id, $transfer['id']], [$item->sample_container_id, $item->sample_id, $item->sample_transfer_id]);
    }
}
