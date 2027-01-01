<?php

namespace Tests\Feature\Custody;

use App\Jobs\BroadcastTrackingChanges;
use App\Models\CustodyEvent;
use App\Models\Disposal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;

/** In the laboratory: analysis, sub-samples, hold and disposal. */
class LaboratoryWorkTest extends CustodyTestCase
{
    public function test_the_full_path_from_collection_to_disposal(): void
    {
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $shelf = $this->shelf($this->analyst, $this->laboratory);
        $this->custody($a, 'stored', ['storage_place_id' => $shelf->id])->assertCreated();
        $use = $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->metal()], 'reason' => 'No rule yet'])->assertCreated()->json('data');
        $this->assertSame('in_analysis', $this->sampleStatus($a));
        $this->act('POST', "/analysis-uses/{$use['id']}/end", ['outcome' => 'returned', 'amount' => 0.1, 'unit' => 'L', 'storage_place_id' => $shelf->id])->assertOk()->assertJsonPath('data.amount_used', 100)->assertJsonPath('data.amount_left', 400);
        $this->assertSame(['received', $shelf->id], [$this->sampleStatus($a), $this->box1($a)->storage_place_id]);

        $this->travel(40)->seconds();
        $disposal = $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'Work finished'])->assertCreated()->json('data');
        $this->ask('POST', "/disposals/{$disposal['id']}/decide", ['approve' => true, 'version' => $disposal['version']])->assertForbidden();
        $approved = $this->by($this->manager)->ask('POST', "/disposals/{$disposal['id']}/decide", ['approve' => true, 'version' => $disposal['version']])->assertOk()->json('data');
        $this->by($this->analyst)->act('POST', "/disposals/{$disposal['id']}/finish", ['method' => 'Acid waste', 'at' => now()->startOfMinute()->toIso8601String(), 'version' => $approved['version']])->assertOk()->assertJsonPath('data.state', 'done');
        $this->assertSame('disposed', $this->sampleStatus($a));
        $this->assertSame(['collected', 'sent', 'received', 'stored', 'analysis_started', 'analysis_returned', 'stored', 'disposed'], $this->entries($a));
        $this->custody($a, 'taken')->assertConflict();
        $record = $this->by($this->manager)->ask('GET', "/samples/{$this->box1($a)->sample_id}/custody")->assertOk();
        $record->assertJsonPath('data.completeness.complete', true)->assertJsonCount(1, 'data.transfers')->assertJsonCount(1, 'data.uses')->assertJsonCount(1, 'data.disposals');
        $this->ask('GET', "/samples/{$this->box1($a)->sample_id}/custody/verify")->assertOk()->assertJsonPath('data.ok', true);
    }

    /** No custody event is written for these, and the laboratory is not in the project: it hears them through the sample. */
    public function test_the_laboratory_hears_every_step_of_a_disposal(): void
    {
        [$a] = $this->bottles();
        $this->delivered([$a]);
        Bus::fake([BroadcastTrackingChanges::class]);
        $said = fn (int $version) => Bus::assertDispatched(BroadcastTrackingChanges::class, fn (BroadcastTrackingChanges $job) => $job->type === 'disposal' && $job->version === $version && $job->samples === [$this->box1($a)->sample_id]);

        $asked = $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'Work finished'])->assertCreated()->json('data');
        $said($asked['version']);
        $approved = $this->by($this->manager)->ask('POST', "/disposals/{$asked['id']}/decide", ['approve' => true, 'version' => $asked['version']])->assertOk()->json('data');
        $said($approved['version']);
        $this->assertNotSame($asked['version'], $approved['version']);
    }

    public function test_only_what_is_there_can_be_used(): void
    {
        [$a] = $this->bottles();
        $lead = $this->metal();
        $this->by($this->researcher)->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$lead]])->assertStatus(409);
        $this->delivered([$a]);
        $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$lead]])->assertStatus(422)->assertJsonPath('code', 'needs_reason');
        $use = $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$lead], 'reason' => 'ok'])->assertCreated()->json('data.id');
        $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$lead], 'reason' => 'ok'])->assertConflict();
        $end = fn (array $v) => $this->act('POST', "/analysis-uses/{$use}/end", $v);
        $end(['outcome' => 'returned', 'amount' => 0.6, 'unit' => 'L'])->assertStatus(422);
        $end(['outcome' => 'returned', 'amount' => 5, 'unit' => 'g'])->assertStatus(422);
        $end(['outcome' => 'returned'])->assertStatus(422);
        $end(['outcome' => 'used_up'])->assertOk()->assertJsonPath('data.amount_left', 0);
        $this->assertSame('in_analysis', $this->sampleStatus($a)); // results come later
        $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$lead], 'reason' => 'ok'])->assertConflict();
    }

    public function test_the_holding_time_before_near_and_after_its_end(): void
    {
        $this->rule(['sample_type' => 'groundwater', 'holding_hours' => 48, 'heavy_metal_id' => null, ...[]]);
        $chromium = $this->metal('CrVI', 'Chromium VI');
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $lead = $this->metal();
        $start = fn (int $metal) => $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$metal]]);
        $this->assertStringContainsString('Chromium VI (hexavalent) is not set', $start($chromium)->assertStatus(422)->json('message')); // never the general rule
        $use = $start($lead)->assertCreated()->json('data.id'); // collected 2026-06-14 03:30 UTC
        $this->act('POST', "/analysis-uses/{$use}/end", ['outcome' => 'returned', 'amount' => 1, 'unit' => 'mL'])->assertOk();
        $this->travelTo(Carbon::parse('2026-06-16 04:00', 'UTC')->setTimezone(config('app.timezone')));
        $this->assertStringContainsString('ended on 2026-06-16 09:30', $start($lead)->assertStatus(422)->json('message'));
    }

    public function test_sub_samples_have_their_own_code_and_history(): void
    {
        [$a] = $this->bottles();
        $this->by($this->researcher)->act('POST', "/containers/{$a}/sub-samples", ['parts' => [['sub_kind' => 'aliquot', 'taken' => 1, 'taken_unit' => 'mL']]])->assertStatus(409);
        $this->delivered([$a]);
        $this->act('POST', "/containers/{$a}/sub-samples", ['parts' => [['sub_kind' => 'aliquot', 'amount' => 600, 'unit' => 'mL', 'taken' => 600, 'taken_unit' => 'mL']]])->assertStatus(422);
        $key = (string) \Illuminate\Support\Str::uuid();
        $parts = ['parts' => [['sub_kind' => 'aliquot', 'amount' => 50, 'unit' => 'mL', 'taken' => 50, 'taken_unit' => 'mL'], ['sub_kind' => 'digest', 'type' => 'hdpe_bottle', 'amount' => 50, 'unit' => 'mL', 'taken' => 0.01, 'taken_unit' => 'L']]];
        $made = $this->act('POST', "/containers/{$a}/sub-samples", $parts, $key)->assertCreated()->assertJsonCount(2, 'data')->json('data');
        $this->act('POST', "/containers/{$a}/sub-samples", $parts, $key)->assertCreated()->assertJsonCount(2, 'data');
        $this->assertSame([[2, 3], [$a, $a], 440.0], [array_column($made, 'number'), array_column($made, 'parent_id'), (float) $this->box1($a)->amount_left]);
        $this->assertSame([['sub_sampled'], $this->analyst->id], [$this->entries($made[0]['id']), $this->box1($made[0]['id'])->holder_id]);
        $this->assertNotSame($this->code($a)->code, $this->code($made[0]['id'])->code);
        $this->scan($this->code($made[1]['id'])->code)->assertOk()->assertJsonPath('data.container.sub_kind', 'digest');
    }

    public function test_the_hold_mark_blocks_disposal(): void
    {
        [$a] = $this->bottles();
        $this->by($this->researcher)->act('PUT', "/containers/{$a}/hold", ['on' => true, 'reason' => 'Court case'])->assertOk();
        $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'on_hold');
        $this->act('PUT', "/containers/{$a}/hold", ['on' => false, 'reason' => 'x'])->assertForbidden();
        $this->by($this->manager)->act('PUT', "/containers/{$a}/hold", ['on' => false, 'reason' => 'Case closed'])->assertOk();
        $own = $this->by($this->researcher)->act('POST', "/containers/{$a}/disposal", ['reason' => 'Old'])->assertCreated()->json('data');
        $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'Old'])->assertConflict();
        $this->act('POST', "/disposals/{$own['id']}/finish", ['method' => 'x', 'version' => 1])->assertConflict();
        $this->by($this->manager)->ask('POST', "/disposals/{$own['id']}/decide", ['approve' => false, 'version' => 1])->assertStatus(422);
        $this->ask('POST', "/disposals/{$own['id']}/decide", ['approve' => false, 'note' => 'Keep it', 'version' => 1])->assertOk();
        $this->assertSame('refused', Disposal::query()->findOrFail($own['id'])->state);
        $this->assertSame('collected', $this->sampleStatus($a));
    }

    public function test_a_rejected_container_is_only_returned_or_disposed_of(): void
    {
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $this->by($this->analyst)->examine($sent, $a, ['result' => 'rejected', 'reason' => 'Wrong bottle'])->assertOk();
        $this->complete($sent)->assertOk();
        $this->assertSame('rejected', $this->sampleStatus($a));
        $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->metal()], 'reason' => 'x'])->assertConflict();
        $this->ask('GET', "/laboratories/{$this->laboratory->id}/custody-board?show=to_send")->assertOk()->assertJsonCount(1, 'data.rows');
        $this->dispatch($this->prepare([$a], ['type' => 'return', 'to_user_id' => $this->researcher->id]))->assertOk();
    }

    public function test_a_seal_number_is_used_once(): void
    {
        [$a, $b] = $this->bottles(2);
        $this->by($this->researcher)->act('POST', "/containers/{$a}/seal", ['number' => 'SEAL-1'])->assertOk();
        $this->act('POST', "/containers/{$b}/seal", ['number' => 'SEAL-1'])->assertStatus(422);
        $this->assertSame('SEAL-1', CustodyEvent::query()->where('sample_container_id', $a)->where('type', 'sealed')->value('seal_number'));
    }
}
