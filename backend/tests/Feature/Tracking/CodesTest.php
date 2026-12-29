<?php

namespace Tests\Feature\Tracking;

use App\Models\ActivityLog;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Services\Tracking\Scans;
use App\Support\Tracking\CodeFormat;
use Illuminate\Support\Facades\DB;

/** Codes: made once, never moved, and a scan that says nothing to people without access. */
class CodesTest extends TrackingTestCase
{
    public function test_every_container_gets_a_code_of_its_own(): void
    {
        [$a, $b] = $this->bottles(2);
        $sample = $this->box1($a)->sample;
        $this->ask('POST', "/samples/{$sample->id}/containers", ['type' => 'glass_jar', 'version' => $sample->version])->assertCreated();
        $codes = TrackingCode::query()->pluck('code');
        $this->assertCount(3, $codes->unique());
        $codes->each(fn (string $code) => $this->assertSame($code, CodeFormat::read($code)));
        $this->assertNotSame($this->code($a)->code, $this->code($b)->code);
    }

    public function test_the_command_only_adds_what_is_missing(): void
    {
        [$a, $b] = $this->bottles(2);
        $kept = $this->code($b)->code;
        DB::table('tracking_codes')->where('active_container_id', $a)->delete(); // as before STEP 15
        $this->artisan('metalindex:tracking-codes')->expectsOutputToContain('1 tracking codes created')->assertSuccessful();
        $this->artisan('metalindex:tracking-codes')->expectsOutputToContain('0 tracking codes created')->assertSuccessful();
        $this->assertSame($kept, $this->code($b)->code);
        $this->assertSame(1, TrackingCode::query()->where('sample_container_id', $a)->count());
    }

    public function test_a_scan_shows_the_container_and_what_the_person_may_do(): void
    {
        $id = $this->bottles()[0];
        $code = $this->code($id)->code;
        $this->scan(strtolower(substr($code, 0, 5).' '.substr($code, 5)))->assertOk()->assertJsonPath('data.container.id', $id)->assertJsonPath('data.container.sample.status', 'collected')
            ->assertJsonPath('data.container.sample.laboratory_status', 'not_sent')->assertJsonPath('data.can.custody', true)->assertJsonPath('data.can.replace', true)->assertJsonStructure(['meta' => ['server_time']]);
        $this->by($this->viewer)->scan($code)->assertOk()->assertJsonPath('data.can', ['custody' => false, 'print' => false, 'link' => false, 'replace' => false, 'export' => false]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'like', '%scan%')->count(), 'Looking is not written down.');
    }

    public function test_unknown_forbidden_and_foreign_codes_give_the_same_answer(): void
    {
        $code = $this->code($this->bottles()[0])->code;
        $wrong = substr($code, 0, 10).($code[10] === '2' ? '3' : '2');
        $answers = [$this->scan($wrong), $this->scan(CodeFormat::make()), $this->scan('https:%2F%2Fevil.example'), $this->by($this->newcomer())->scan($code), $this->by($this->analyst)->scan($code)];
        foreach ($answers as $answer) {
            $answer->assertNotFound();
            $this->assertSame(['success' => false, 'message' => 'Sample not found.', 'code' => 'sample_not_found'], $answer->json());
        }
        $this->atLaboratory($this->code(SampleContainer::query()->value('id'))->sample_container_id);
        $this->by($this->analyst)->scan($code)->assertOk();
    }

    public function test_guessing_is_stopped_and_logged(): void
    {
        $code = $this->code($this->bottles()[0])->code;
        for ($i = 0; $i < Scans::MAX_WRONG; $i++) {
            $this->scan(CodeFormat::make())->assertNotFound();
        }
        $this->scan($code)->assertTooManyRequests();
        $log = ActivityLog::query()->where('action', 'scan_failures')->sole();
        $this->assertStringNotContainsString($code, (string) json_encode($log->toArray()));
    }

    public function test_a_replaced_code_leads_to_the_same_container(): void
    {
        $id = $this->bottles()[0];
        $old = $this->code($id);
        $this->ask('POST', "/codes/{$old->id}/replace", [])->assertUnprocessable();
        $this->by($this->researcher)->ask('POST', "/codes/{$old->id}/replace", ['reason' => 'Lost'])->assertForbidden();
        $new = $this->by($this->manager)->ask('POST', "/codes/{$old->id}/replace", ['reason' => 'The label was lost'])->assertOk()->json('data.code.text');
        $this->scan($old->code)->assertOk()->assertJsonPath('data.container.id', $id)->assertJsonPath('data.code.status', 'replaced')->assertJsonPath('data.code.replace_reason', 'The label was lost');
        $this->scan($new)->assertOk()->assertJsonPath('data.container.id', $id)->assertJsonPath('data.code.status', 'active');
        $this->ask('POST', "/codes/{$old->id}/replace", ['reason' => 'Again'])->assertConflict();
        $this->ask('GET', "/containers/{$id}/codes")->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(1, ActivityLog::query()->where('action', 'tracking_code_replaced')->count());
    }

    public function test_a_pre_printed_label_is_linked_once(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->preprint(3)->assertAccepted()->assertJsonPath('data.unused', 3);
        [$first, $second] = TrackingCode::query()->where('status', 'unused')->orderBy('id')->get()->all();
        $this->by($this->researcher)->scan($first->code)->assertOk()->assertJsonPath('data.container', null)->assertJsonPath('data.code.status', 'unused');
        $this->ask('POST', "/containers/{$a}/codes", ['code' => $first->code])->assertOk();
        $this->assertSame($first->id, $this->code($a)->id);
        $this->ask('POST', "/containers/{$b}/codes", ['code' => $first->code])->assertConflict()->assertJsonPath('code', 'code_used');
        // The label of a is on the bottle: only a manager puts another one there, with a reason.
        TrackingCode::query()->whereKey($first->id)->update(['prints' => 1]);
        $this->ask('POST', "/containers/{$a}/codes", ['code' => $second->code, 'reason' => 'Torn'])->assertForbidden();
        $this->by($this->manager)->ask('POST', "/containers/{$a}/codes", ['code' => $second->code])->assertUnprocessable();
        $this->ask('POST', "/containers/{$a}/codes", ['code' => $second->code, 'reason' => 'Torn'])->assertOk();
        $this->ask('POST', "/containers/{$b}/codes", ['code' => $first->code])->assertConflict();
        $this->ask('POST', "/containers/{$b}/codes", ['code' => CodeFormat::make()])->assertUnprocessable();
    }

    public function test_the_database_refuses_a_second_active_code_and_a_code_used_twice(): void
    {
        [$a, $b] = $this->bottles(2);
        $row = (array) DB::table('tracking_codes')->where('active_container_id', $a)->first();
        unset($row['id']);
        foreach ([['code' => CodeFormat::make()], ['active_container_id' => $b, 'sample_container_id' => $b], ['active_container_id' => null]] as $change) {
            try {
                DB::transaction(fn () => DB::table('tracking_codes')->insert([...$row, ...$change]));
                $this->fail('The database took '.json_encode($change));
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_code_never_changes_its_container_or_goes_away(): void
    {
        [$a, $b] = $this->bottles(2);
        $code = $this->code($a);
        $this->assertThrows(fn () => $code->update(['sample_container_id' => $b]), \App\Exceptions\ImmutableRecordException::class);
        $this->assertThrows(fn () => $code->fresh()->delete(), \App\Exceptions\ImmutableRecordException::class);
        // A removed container keeps its number and its code.
        $sample = $this->box1($b)->sample;
        $this->ask('DELETE', "/samples/{$sample->id}/containers/{$b}", ['version' => $sample->version, 'reason' => 'Broken'])->assertOk();
        $this->ask('POST', "/samples/{$sample->id}/containers", ['type' => 'glass_jar', 'version' => $sample->fresh()->version])->assertCreated()->assertJsonPath('data.containers.1.number', 3);
        $this->scan($this->code($b)->code)->assertOk()->assertJsonPath('data.container.removed', true)->assertJsonPath('data.can.custody', false);
    }

    public function test_the_picture_of_a_code_is_not_for_everybody(): void
    {
        $code = $this->code($this->bottles()[0]);
        $url = "/codes/{$code->id}/image?symbol=qr&format=svg";
        $this->assertStringContainsString('<svg', $this->ask('GET', $url)->assertOk()->getContent());
        $this->by($this->viewer)->ask('GET', $url)->assertForbidden();
        $this->by($this->analyst)->ask('GET', $url)->assertNotFound();
        $this->by($this->newcomer())->ask('GET', $url)->assertNotFound();
    }
}
