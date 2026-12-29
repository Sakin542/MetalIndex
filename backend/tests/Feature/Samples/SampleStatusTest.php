<?php

namespace Tests\Feature\Samples;

use App\Enums\SampleStatus;
use App\Models\Sample;
use App\Models\SampleStatusChange;
use App\Services\Samples\SampleStatuses;

class SampleStatusTest extends SampleTestCase
{
    /** Written out here, so that a change of the rules is noticed. */
    private const ALLOWED = [
        'planned' => ['collected', 'cancelled'],
        'collected' => ['stored', 'sent_to_laboratory', 'lost', 'damaged', 'cancelled', 'disposed'],
        'stored' => ['sent_to_laboratory', 'lost', 'damaged', 'cancelled', 'disposed'],
        'sent_to_laboratory' => ['received', 'rejected', 'lost', 'damaged'],
        'received' => ['in_analysis', 'sent_to_laboratory', 'rejected', 'lost', 'damaged', 'disposed'],
        'in_analysis' => ['completed', 'lost', 'damaged'],
        'completed' => ['disposed'], 'rejected' => ['disposed'], 'damaged' => ['disposed'],
        'lost' => [], 'cancelled' => [], 'disposed' => [],
    ];

    private const BY_HAND = ['planned', 'collected', 'stored', 'cancelled', 'lost', 'damaged'];

    /** A sample with this status and no history to go back to. @return array{id: int} */
    private function with(string $status): array
    {
        $sample = $this->sample(['sampling_site_id' => $this->place->id, 'sample_type' => 'groundwater', 'status' => $status, 'collected_by' => $this->researcher->id, 'time_unknown_reason' => 'Test']);
        $sample->containers()->create(['number' => 1, 'type' => 'hdpe_bottle']);

        return ['id' => $sample->id];
    }

    public function test_every_change_is_allowed_or_refused_as_written(): void
    {
        foreach (self::ALLOWED as $from => $allowed) {
            foreach (array_diff(array_keys(self::ALLOWED), [$from]) as $to) {
                $answer = $this->move($sample = $this->with($from), $to, 'Because');
                $possible = in_array($to, $allowed, true);
                $expected = $possible && in_array($to, self::BY_HAND, true) ? 200 : 409;
                $this->assertSame($expected, $answer->status(), "{$from} to {$to}: ".$answer->json('message'));
                $this->assertSame($expected === 200 ? $to : $from, Sample::query()->findOrFail($sample['id'])->status->value);
                $expected === 409 && $answer->assertJsonPath('code', $possible ? 'status_not_by_hand' : 'status_not_allowed');
            }
        }
    }

    public function test_the_laboratory_can_be_reached_by_later_steps(): void
    {
        $sample = Sample::query()->findOrFail($this->with('collected')['id']);
        foreach (['sent_to_laboratory', 'received', 'in_analysis', 'completed'] as $status) {
            app(SampleStatuses::class)->move($sample, SampleStatus::from($status), $this->analyst);
        }
        $this->assertSame('completed', $sample->refresh()->status->value);
    }

    public function test_some_need_a_reason(): void
    {
        foreach (['lost', 'damaged', 'cancelled'] as $status) {
            $this->move($sample = $this->with('collected'), $status)->assertUnprocessable()->assertJsonValidationErrorFor('reason');
            $this->move($sample, $status, 'Dropped')->assertOk()->assertJsonPath('data.status_changes.0.reason', 'Dropped');
        }
        $this->move($this->with('collected'), 'stored')->assertOk();
    }

    public function test_collected_needs_a_complete_record(): void
    {
        $plan = $this->add(['status' => 'planned', 'sample_type' => 'soil', 'collection_date' => null, 'collection_time' => null, 'collected_by' => null, 'containers' => null]);
        $this->assertSame(['planned', null], [$plan['status'], $plan['entered_at']]);
        $answer = $this->move($plan, 'collected')->assertUnprocessable()->assertJsonPath('code', 'collection_incomplete');
        $this->assertSame(['collection_date', 'collected_by', 'depth_top', 'containers'], array_keys($answer->json('errors')));
        $done = $this->edit($plan, ['status' => 'collected', ...$this->record(['sample_type' => 'soil', 'depth_top' => 0, 'depth_bottom' => 15, 'depth_unit' => 'cm'])])->assertOk()->json('data');
        $this->assertSame(['collected', '2026-06-15T10:00:00+00:00', ['planned', 'collected']], [$done['status'], $done['entered_at'], array_column($done['status_changes'], 'to')]);
    }

    public function test_a_manager_goes_back_one_status_and_the_history_stays(): void
    {
        $sample = $this->add();
        $this->move($sample, 'stored')->assertOk();
        $this->by($this->researcher)->move($sample, 'collected', 'Wrong click')->assertForbidden();
        $this->by($this->manager)->move($sample, 'collected')->assertUnprocessable()->assertJsonValidationErrorFor('reason');
        $this->move($sample, 'collected', 'Wrong click')->assertOk()->assertJsonPath('data.can.back', null);
        $changes = $this->ask('GET', "/samples/{$sample['id']}")->json('data.status_changes');
        $this->assertSame([[null, 'collected', null], ['collected', 'stored', null], ['stored', 'collected', 'Wrong click']], array_map(fn (array $c) => [$c['from'], $c['to'], $c['reason']], $changes));
        // A cancelled sample too.
        $this->move($sample, 'cancelled', 'x')->assertOk()->assertJsonPath('data.can.back', 'collected');
        $this->move($sample, 'collected', 'Was right')->assertOk();
        // Not two at once.
        $plan = $this->add(['status' => 'planned']);
        $this->move($plan, 'collected')->assertOk();
        $this->move($plan, 'stored')->assertOk();
        $this->move($plan, 'planned', 'x')->assertConflict();
    }

    public function test_of_two_people_only_one_succeeds(): void
    {
        $sample = $this->add();
        $this->by($this->researcher)->move($sample, 'stored', version: $sample['version'])->assertOk();
        $this->by($this->manager)->move($sample, 'lost', 'Not found', $sample['version'])->assertConflict();
        $this->ask('GET', "/samples/{$sample['id']}")->assertJsonPath('data.status', 'stored')->assertJsonCount(2, 'data.status_changes');
    }

    public function test_a_line_of_the_history_cannot_change(): void
    {
        $line = SampleStatusChange::query()->where('sample_id', $this->add()['id'])->firstOrFail();
        foreach ([fn () => $line->update(['reason' => 'x']), fn () => $line->delete()] as $try) {
            try {
                $try();
                $this->fail('It changed.');
            } catch (\LogicException) {
                $this->assertNull(SampleStatusChange::query()->findOrFail($line->id)->reason);
            }
        }
    }

    public function test_bulk_says_what_failed_and_why(): void
    {
        [$a, $b, $c] = [$this->add(), $this->add(), $this->add(['status' => 'planned'])];
        $answer = $this->ask('POST', '/samples/bulk', ['action' => 'store', 'ids' => [$a['id'], $b['id'], $c['id'], 99999]])->assertOk();
        $this->assertSame([true, true, false, false], array_column($answer->json('data'), 'ok'));
        $this->assertStringContainsString('cannot become Stored', $answer->json('data.2.message'));
        $this->assertSame(['done' => 2, 'failed' => 2], $answer->json('meta'));
        $this->ask('POST', '/samples/bulk', ['action' => 'cancel', 'ids' => [$a['id']]])->assertUnprocessable()->assertJsonValidationErrorFor('reason');
        $this->ask('POST', '/samples/bulk', ['action' => 'cancel', 'ids' => [$a['id']], 'reason' => 'Wrong site'])->assertOk()->assertJsonPath('data.0.ok', true);
    }
}
