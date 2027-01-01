<?php

namespace Tests\Feature\Laboratory;

use App\Models\LaboratoryReport;
use Illuminate\Support\Facades\DB;

/** Live counts, the median and the search for a laboratory. */
class DashboardTest extends LaboratoryTestCase
{
    public function test_the_numbers_come_from_the_records(): void
    {
        $i = $this->instrument(['calibration_interval_days' => 30]);
        $this->act('POST', "/instruments/{$i->id}/calibrations", ['kind' => 'calibration', 'done_on' => '2026-05-01', 'done_by' => 'x', 'result' => 'passed'])->assertCreated();
        $this->instrument();
        $this->authorizes($this->analyst, $this->approvedMethod()['id'], ['valid_until' => '2026-07-14']);
        [[$a], [$b]] = [$this->bottles(), $this->bottles()];
        $this->onTheWay([$a]);
        $this->delivered([$b]);
        $data = $this->by($this->reader)->ask('GET', $this->lab('/dashboard'))->assertOk()->json('data');
        $this->assertSame([1, ['available' => 2], 1, true, 1, 1], [$data['samples']['to_receive'], $data['instruments'], count($data['calibration']), $data['calibration'][0]['late'], $data['without_interval'], count($data['authorizations'])]);
        $this->assertSame(['count' => 0, 'median' => null, 'enough' => 5], $data['turnaround']);
        foreach ([$this->viewer, $this->manager] as $user) {
            $this->by($user)->ask('GET', $this->lab('/dashboard'))->assertForbidden();
        }
    }

    public function test_a_median_needs_enough_reports(): void
    {
        foreach ([1, 2, 3, 30, 9] as $n => $days) {
            if ($n === 4) {
                $this->by($this->reader)->ask('GET', $this->lab('/dashboard'))->assertJsonPath('data.turnaround.median', null)->assertJsonPath('data.turnaround.count', 4);
            }
            LaboratoryReport::query()->create(['laboratory_id' => $this->laboratory->id, 'number' => "M-{$n}", 'received_on' => '2026-04-01', 'issued_on' => \Illuminate\Support\Carbon::parse('2026-04-01')->addDays($days), 'created_by' => $this->analyst->id, 'request_key' => self::key()])->forceFill(['state' => 'received'])->save();
        }
        $this->assertEquals(3, $this->by($this->reader)->ask('GET', $this->lab('/dashboard'))->assertJsonPath('data.turnaround.count', 5)->json('data.turnaround.median'));
    }

    public function test_the_search_answers_with_facts_in_the_order_of_the_names(): void
    {
        $i = $this->instrument();
        $this->approvedMethod(['Pb'], ['instrument_ids' => [$i->id]], [['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'unit' => 'ug/L', 'quantification_limit' => 0.5]]);
        $this->draftMethod();
        $find = fn (string $type = 'groundwater') => $this->by($this->researcher)->ask('GET', "/capabilities?metal_id={$this->id('Pb')}&sample_type={$type}")->assertOk();
        $find()->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.methods')->assertJsonPath('data.0.methods.0.performances.0.quantification_limit', '0.5')->assertJsonPath('data.0.methods.0.instruments.0.state', 'available')->assertJsonPath('data.0.methods.0.accreditation.state', 'not_checked');
        $find('soil')->assertJsonCount(0, 'data');
        $this->by($this->boss)->ask('PUT', $this->lab('/state'), ['state' => 'suspended', 'reason' => 'x', 'version' => $this->laboratory->refresh()->version])->assertOk();
        $find()->assertJsonCount(0, 'data');
    }

    public function test_more_rows_do_not_need_more_queries(): void
    {
        $count = function (string $path) {
            $this->fresh();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->by($this->head)->ask('GET', $path)->assertOk();

            return count(DB::getQueryLog());
        };
        $paths = [$this->lab('/methods'), $this->lab('/instruments'), $this->lab('/people'), $this->lab('/authorizations'), $this->lab('/reports'), $this->lab('/dashboard'), "/capabilities?metal_id={$this->id('Pb')}&sample_type=groundwater"];
        $one = function () {
            $i = $this->instrument();
            $this->authorizes($this->analyst, $this->approvedMethod(['Pb'], ['instrument_ids' => [$i->id]], [['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'unit' => 'ug/L', 'quantification_limit' => 0.5]])['id'], ['valid_until' => '2026-07-01']);
            $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => self::key(), 'customer' => 'x'])->assertCreated();
        };
        $one();
        $one();
        $before = array_map($count, $paths);
        array_map(fn () => $one(), range(1, 4));
        $this->assertSame(array_combine($paths, $before), array_combine($paths, array_map($count, $paths)));
    }
}
