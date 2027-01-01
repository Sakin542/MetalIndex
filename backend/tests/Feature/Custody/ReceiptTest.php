<?php

namespace Tests\Feature\Custody;

use App\Enums\UserRole;
use App\Models\CustodyProblem;
use App\Models\SampleTransferItem;
use App\Models\User;

class ReceiptTest extends CustodyTestCase
{
    private function colleague(): User
    {
        $user = $this->another(UserRole::LabAnalyst);
        $this->laboratory->members()->create(['user_id' => $user->id]);

        return $user;
    }

    public function test_two_people_receive_together_and_each_container_counts_once(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b]);
        $second = $this->colleague();
        $scan = fn (int $id) => $this->ask('POST', "/transfers/{$sent['id']}/scans", ['code' => $this->code($id)->code])->assertOk();
        $this->by($this->analyst);
        $scan($a)->assertJsonPath('data.result', 'found');
        $this->by($second);
        $scan($a)->assertJsonPath('data.result', 'repeat')->assertJsonPath('data.transfer.counted', 1);
        $scan($b)->assertJsonPath('data.result', 'found')->assertJsonPath('data.transfer.state', 'partly_received');
        $this->ask('PUT', "/transfers/{$sent['id']}/items", ['containers' => [$a, $b], ...self::fine()])->assertOk();
        $this->assertSame($this->researcher->id, $this->box1($a)->holder_id); // not before the signature
        $done = $this->complete($sent)->assertOk()->assertJsonPath('data.state', 'received');
        $this->assertSame([$second->id, $this->laboratory->id, 'received'], [$this->box1($a)->holder_id, $this->box1($a)->laboratory_id, $this->sampleStatus($a)]);
        $this->by($this->analyst)->ask('PUT', "/transfers/{$sent['id']}/items", ['containers' => [$a], 'condition' => 'damaged'])->assertConflict();
        $this->assertCount(2, $done->json('data.signatures'));
    }

    public function test_something_wrong_is_not_plainly_accepted(): void
    {
        [$a, $b, $c] = $this->bottles(3);
        $sent = $this->onTheWay([$a, $b, $c]);
        $this->by($this->analyst);
        $this->complete($sent)->assertConflict()->assertJsonPath('code', 'nothing_counted');
        $this->examine($sent, $a, ['label_readable' => null])->assertOk();
        $this->complete($sent)->assertStatus(422)->assertJsonPath('code', 'receipt_not_ready');
        $this->examine($sent, $a, ['seal_state' => 'broken'])->assertOk();
        $this->complete($sent)->assertStatus(422);
        $this->examine($sent, $a, ['seal_state' => 'broken', 'result' => 'problem'])->assertOk();
        $this->complete($sent)->assertStatus(422);
        $this->examine($sent, $a, ['seal_state' => 'broken', 'result' => 'problem', 'reason' => 'Lid loose'])->assertOk();
        $this->examine($sent, $b, ['condition' => 'damaged', 'result' => 'rejected', 'reason' => 'Empty'])->assertOk();
        $this->examine($sent, $c)->assertOk();
        $this->complete($sent)->assertOk();
        $this->assertSame('received', $this->sampleStatus($a)); // the others differ
        $this->assertEqualsCanonicalizing(['accepted_problem', 'broken_seal', 'condition', 'rejected'], CustodyProblem::query()->pluck('kind')->map->value->all());
        $this->assertGreaterThanOrEqual(1, $this->manager->notifications()->where('type', 'container_problem')->count());
        $this->ask('GET', "/samples/{$this->box1($a)->sample_id}/custody")->assertOk()->assertJsonPath('data.summary', '2 of 3 received, 1 rejected')->assertJsonPath('data.completeness.complete', false);
    }

    public function test_the_arrival_temperature_is_compared_only_with_a_range_that_was_set(): void
    {
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $this->by($this->analyst);
        $warm = fn (float $value) => $this->act('POST', "/transfers/{$sent['id']}/temperatures", ['value' => $value, 'thermometer' => 'T-9', 'measured_at' => now()->toIso8601String()]);
        $warm(21)->assertOk()->assertJsonPath('data.temperatures.0.range', 'Range not set')->assertJsonPath('data.temperatures.0.is_outside', null);
        $this->ask('PUT', "/laboratories/{$this->laboratory->id}/receipt-settings", ['temperature_min' => 1, 'temperature_max' => 6, 'sample_number_format' => 'LAB-{year}-{number}'])->assertOk();
        $warm(9.5)->assertOk()->assertJsonPath('data.temperatures.1.is_outside', true);
        $this->assertSame(1, CustodyProblem::query()->where('kind', 'temperature')->count());
        $this->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertStatus(422); // the cooler was too warm
        $this->examine($sent, $a, ['result' => 'problem', 'reason' => 'Too warm'])->assertOk();
        $this->complete($sent)->assertOk()->assertJsonPath('data.items.0.laboratory_number', 'LAB-2026-0001');
    }

    public function test_a_laboratory_number_is_unique_in_the_laboratory(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b]);
        $this->by($this->analyst)->examine($sent, $a, ['laboratory_number' => 'X-1'])->assertOk();
        $this->examine($sent, $b, ['laboratory_number' => 'X-1'])->assertStatus(422);
        $this->assertSame(1, SampleTransferItem::query()->where('laboratory_number', 'X-1')->count());
    }

    public function test_an_unexpected_container_is_a_problem_and_never_added(): void
    {
        [$a] = $this->bottles();
        [$other] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $this->by($this->analyst)->ask('POST', "/transfers/{$sent['id']}/scans", ['code' => $this->code($other)->code])->assertNotFound()->assertJsonPath('message', 'Sample not found.');
        $this->assertSame([$other], CustodyProblem::query()->where('kind', 'unexpected')->pluck('sample_container_id')->all());
        $this->assertSame([$a], SampleTransferItem::query()->where('sample_transfer_id', $sent['id'])->pluck('sample_container_id')->all());
        $foreign = $this->foreignCode($this->foreignContainer());
        $this->by($this->analyst)->ask('POST', "/transfers/{$sent['id']}/scans", ['code' => $foreign])->assertNotFound();
        $this->assertSame(1, CustodyProblem::query()->where('kind', 'unexpected')->count());
    }

    public function test_a_missing_container_can_still_arrive_later(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b]);
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk()->assertJsonPath('data.items.1.result', 'missing');
        $this->assertSame('sent_to_laboratory', $this->sampleStatus($a)); // one is still on its way
        $this->examine($sent, $b)->assertOk();
        $this->complete($sent)->assertOk()->assertJsonPath('data.state', 'received');
        $this->assertSame('received', $this->sampleStatus($b));
    }

    public function test_another_laboratory_cannot_open_or_receive_it(): void
    {
        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $stranger = $this->another(UserRole::LabAnalyst);
        $this->inLaboratory($stranger);
        $this->by($stranger)->ask('GET', "/transfers/{$sent['id']}")->assertNotFound();
        $this->ask('POST', "/transfers/{$sent['id']}/scans", ['code' => $this->code($a)->code])->assertNotFound();
        $this->ask('GET', "/laboratories/{$this->laboratory->id}/custody-board")->assertNotFound();
        $this->by($this->analyst)->ask('GET', "/laboratories/{$this->laboratory->id}/custody-board?show=to_receive")->assertOk()->assertJsonPath('data.counts.to_receive', 1)->assertJsonCount(1, 'data.rows');
    }
}
