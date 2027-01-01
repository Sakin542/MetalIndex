<?php

namespace Tests\Feature\Laboratory;

use App\Models\LaboratoryMember;
use App\Models\Laboratory;
use App\Enums\LaboratoryRole;
use App\Models\AnalysisUse;
use App\Models\CalibrationPermit;
use App\Models\Instrument;
use App\Models\InstrumentCalibration;
use App\Models\InstrumentLog;
use Illuminate\Support\Carbon;

/** Instruments: states, calibration and the logbook. */
class InstrumentTest extends LaboratoryTestCase
{
    private function state(Instrument $i, string $to, string $reason = 'Test')
    {
        return $this->ask('PUT', "/instruments/{$i->id}/state", ['state' => $to, 'reason' => $reason, 'version' => $i->refresh()->version]);
    }

    private function calibrate(Instrument $i, array $values = [], ?string $key = null)
    {
        return $this->act('POST', "/instruments/{$i->id}/calibrations", ['kind' => 'calibration', 'done_on' => '2026-06-14', 'done_by' => 'Service', 'result' => 'passed', ...$values], $key);
    }

    public function test_two_laboratories_of_the_organization_number_their_instruments_without_a_clash(): void
    {
        $first = $this->instrument();
        $other = Laboratory::factory()->create();
        LaboratoryMember::query()->create(['laboratory_id' => $other->id, 'user_id' => $this->head->id, 'role' => LaboratoryRole::Manager]);
        $this->fresh();
        $new = ['name' => 'Balance', 'instrument_type' => 'Balance', 'no_serial_reason' => 'None on it'];

        $code = $this->by($this->head)->ask('POST', "/laboratories/{$other->id}/instruments", $new)->assertCreated()->json('data.instrument_code');
        $this->assertNotSame($first->instrument_code, $code);
        $this->ask('POST', "/laboratories/{$other->id}/instruments", [...$new, 'instrument_code' => $first->instrument_code])->assertUnprocessable()->assertJsonValidationErrors('instrument_code');
    }

    public function test_the_serial_number_is_unique_with_the_manufacturer_in_one_laboratory(): void
    {
        $new = ['name' => 'A', 'instrument_type' => 'ICP-MS', 'manufacturer' => 'Maker', 'serial_number' => 'S1'];
        $this->by($this->head)->ask('POST', $this->lab('/instruments'), $new)->assertCreated()->assertJsonPath('data.state', 'available')->assertJsonPath('data.calibration_interval_days', null)->assertJsonPath('data.code', fn ($code) => $code !== null);
        $this->ask('POST', $this->lab('/instruments'), $new)->assertUnprocessable()->assertJsonValidationErrors('serial_number');
        $this->ask('POST', $this->lab('/instruments'), [...$new, 'manufacturer' => 'Else'])->assertCreated();
        $this->ask('POST', $this->lab('/instruments'), ['name' => 'B', 'instrument_type' => 'Balance'])->assertUnprocessable()->assertJsonValidationErrors('no_serial_reason');
        $this->ask('POST', $this->lab('/instruments'), ['name' => 'B', 'instrument_type' => 'Balance', 'no_serial_reason' => 'Plate is gone'])->assertCreated();
        foreach ([$this->analyst, $this->quality, $this->reader, $this->viewer] as $user) {
            $this->by($user)->ask('POST', $this->lab('/instruments'), [...$new, 'serial_number' => 'S9'])->assertForbidden();
        }
    }

    public function test_every_change_of_state_that_is_not_allowed_is_refused(): void
    {
        $i = $this->instrument();
        $allowed = ['available' => ['in_use', 'maintenance', 'out_of_service', 'retired'], 'in_use' => ['available', 'maintenance', 'out_of_service'], 'maintenance' => ['available', 'out_of_service', 'retired'], 'out_of_service' => ['available', 'maintenance', 'retired'], 'retired' => []];
        foreach (array_keys($allowed) as $from) {
            foreach (array_keys($allowed) as $to) {
                Instrument::query()->whereKey($i->id)->toBase()->update(['operational_status' => $from]);
                $ok = in_array($to, $allowed[$from], true);
                $this->assertSame($ok ? 200 : 409, $this->state($i, $to)->status(), "{$from} to {$to}");
                $this->assertSame($ok ? $to : $from, $i->refresh()->operational_status->value);
            }
        }
        $this->ask('PUT', "/instruments/{$i->id}/state", ['state' => 'available', 'version' => $i->version])->assertUnprocessable()->assertJsonValidationErrors('reason');
        // An analyst sets the state; only a manager retires it.
        $j = $this->instrument();
        $this->by($this->analyst);
        $this->state($j, 'retired')->assertForbidden();
        $this->state($j, 'in_use')->assertOk();
        $this->by($this->quality);
        $this->state($j, 'available')->assertForbidden();
        $this->assertDatabaseHas('instrument_logs', ['instrument_id' => $j->id, 'kind' => 'state', 'from_state' => 'available', 'to_state' => 'in_use', 'text' => 'Test', 'user_id' => $this->analyst->id]);
    }

    public function test_a_late_calibration_blocks_use_until_a_manager_allows_it_once(): void
    {
        $i = $this->instrument(['calibration_interval_days' => 30]);
        $this->calibrate($i, ['done_on' => '2026-05-15'])->assertCreated()->assertJsonPath('data.next_due_on', '2026-06-14');
        $this->by($this->analyst);
        $this->state($i, 'in_use')->assertOk(); // due today: not late yet
        $this->state($i, 'available')->assertOk();

        $this->travelTo(Carbon::parse('2026-06-14 18:30', 'UTC')); // 00:30 on the 15th in Dhaka
        $this->fresh();
        $this->by($this->analyst)->state($i, 'in_use')->assertConflict()->assertJsonPath('code', 'calibration_late');
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $use = fn () => $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->id('Pb')], 'reason' => 'ok', 'instrument_id' => $i->id]);
        $use()->assertConflict()->assertJsonPath('code', 'calibration_late');
        $this->assertSame(0, AnalysisUse::query()->count());

        $this->act('POST', "/instruments/{$i->id}/permits", ['reason' => 'x'])->assertForbidden();
        $this->by($this->head)->act('POST', "/instruments/{$i->id}/permits", ['reason' => 'Service comes tomorrow'], $key = self::key())->assertCreated()->assertJsonPath('data.permit.reason', 'Service comes tomorrow');
        $this->act('POST', "/instruments/{$i->id}/permits", ['reason' => 'Service comes tomorrow'], $key)->assertCreated();
        $this->assertSame(1, CalibrationPermit::query()->count());
        $this->by($this->analyst);
        $id = $use()->assertCreated()->json('data.id');
        $this->act('POST', "/analysis-uses/{$id}/end", ['outcome' => 'returned', 'amount' => 1, 'unit' => 'mL'])->assertOk();
        $use()->assertConflict()->assertJsonPath('code', 'calibration_late'); // once
        $this->assertDatabaseHas('analysis_uses', ['id' => $id, 'calibration_permit_id' => CalibrationPermit::query()->value('id')]);
        $this->by($this->head)->ask('GET', "/instruments/{$i->id}/calibrations")->assertJsonPath('data.permits.0.used_by', $this->analyst->name)->assertJsonPath('data.permits.0.was_due_on', '2026-06-14');
    }

    public function test_a_failed_calibration_takes_it_out_of_service_and_lists_the_analyses(): void
    {
        $i = $this->instrument();
        $this->calibrate($i, ['done_on' => '2026-06-13'])->assertCreated()->assertJsonPath('data.next_due_on', null); // no interval: nothing is made up
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $use = $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->id('Pb')], 'reason' => 'ok', 'instrument_id' => $i->id])->assertCreated()->json('data.id');
        $before = AnalysisUse::query()->findOrFail($use)->getAttributes();
        $this->travel(1)->hours();
        $this->by($this->analyst)->calibrate($i, ['result' => 'failed', 'next_due_on' => '2027-01-01', 'note' => 'Drift'], $key = self::key())->assertCreated()->assertJsonPath('data.next_due_on', null);
        $this->calibrate($i, ['result' => 'failed', 'next_due_on' => '2027-01-01', 'note' => 'Drift'], $key)->assertCreated();
        $this->assertSame(2, InstrumentCalibration::query()->count());
        $this->assertSame('out_of_service', $i->refresh()->operational_status->value);
        $this->ask('GET', "/instruments/{$i->id}/calibrations")->assertJsonCount(1, 'data.calibrations.0.to_review')->assertJsonPath('data.calibrations.0.to_review.0.id', $use)->assertJsonPath('data.newest_failed', true);
        $this->assertSame($before, AnalysisUse::query()->findOrFail($use)->getAttributes());
        $this->assertStringContainsString('1 analyses', $this->head->notifications()->where('type', 'laboratory_due')->sole()->data['message']);
        $this->state($i, 'available')->assertConflict()->assertJsonPath('code', 'calibration_failed');
        $this->calibrate($i)->assertCreated();
        $this->assertSame('out_of_service', $i->refresh()->operational_status->value); // a person puts it back
        $this->state($i, 'available')->assertOk();
    }

    public function test_the_logbook_is_only_added_to(): void
    {
        $i = $this->instrument();
        $this->by($this->analyst);
        $id = $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'fault', 'text' => '=HYPERLINK("x")'], $key = self::key())->assertCreated()->json('data.id');
        $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'fault', 'text' => '=HYPERLINK("x")'], $key)->assertCreated()->assertJsonPath('data.id', $id);
        foreach (['PUT', 'DELETE', 'PATCH'] as $method) {
            $this->ask($method, "/instruments/{$i->id}/logs/{$id}", ['text' => 'y'])->assertStatus(404);
        }
        $entry = InstrumentLog::query()->findOrFail($id);
        foreach ([fn () => $entry->fill(['text' => 'y'])->save(), fn () => $entry->delete()] as $change) {
            try {
                $change();
                $this->fail('The entry was changed.');
            } catch (\Throwable $e) {
                $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
            }
        }
        $this->act('POST', "/instruments/{$i->id}/logs", ['corrects_id' => $id, 'text' => 'Lamp broken'])->assertCreated()->assertJsonPath('data.kind', 'fault')->assertJsonPath('data.corrects_id', $id);
        $this->act('POST', "/instruments/{$i->id}/logs", ['corrects_id' => 999, 'text' => 'x'])->assertUnprocessable();
        $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'calibration', 'text' => 'x'])->assertUnprocessable();
        $csv = $this->ask('GET', "/instruments/{$i->id}/logs/export")->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->by($this->reader)->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'fault', 'text' => 'x'])->assertForbidden();
        $this->ask('GET', "/instruments/{$i->id}/logs")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_code_opens_the_instrument_only_for_people_who_may_see_it(): void
    {
        $code = $this->ask('GET', "/instruments/{$this->instrument()->id}")->json('data.code');
        $this->by($this->analyst)->scan($code)->assertOk()->assertJsonPath('data.instrument.name', 'Spectrometer');
        $other = $this->inLaboratory($stranger = $this->another(\App\Enums\UserRole::LabAnalyst));
        $this->fresh();
        $this->assertStringNotContainsString('Spectrometer', $this->by($stranger)->scan($code)->getContent());
        $i = Instrument::query()->firstOrFail();
        $this->ask('GET', "/instruments/{$i->id}")->assertNotFound();
        $this->by($this->head)->ask('GET', "/instruments/{$i->id}/label")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->ask('POST', "/instruments/{$i->id}/code", ['reason' => 'Torn off'])->assertOk()->assertJsonPath('data.code', fn ($new) => $new !== $code);
        $this->scan($code)->assertOk()->assertJsonPath('data.code.status', 'replaced');
    }
}
