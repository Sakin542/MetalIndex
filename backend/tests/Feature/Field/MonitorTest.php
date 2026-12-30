<?php

namespace Tests\Feature\Field;

use App\Models\FieldNote;
use App\Models\FieldValidationResult;
use Illuminate\Support\Str;

/** The field monitor, and what open pages are told. */
class MonitorTest extends FieldTestCase
{
    public function test_the_monitor_shows_the_field_work(): void
    {
        $this->ask('GET', "{$this->path}/field-monitor")->assertForbidden();
        $this->package()->assertOk();
        $this->start();
        $this->sync([$this->water(), $this->water(['qc_kind' => 'field_blank']), $this->item('site_status', ['site' => "#{$this->sites[0]->id}", 'status' => 'done']), $this->item('note', ['kind' => 'note', 'body' => 'Dog', 'mark' => 'problem'])],
            [['visit_id' => $this->visitId, 'waiting' => 2, 'drafts' => 0]])->assertOk();
        $data = $this->by($this->manager)->ask('GET', "{$this->path}/field-monitor")->assertOk()->json('data');
        $visit = $data['visits'][0];
        $this->assertSame([['total' => 2, 'done' => 1, 'skipped' => 0, 'to_approve' => 0], ['planned' => 2, 'collected' => 1, 'qc' => 1]], [$visit['sites'], $visit['samples']]);
        $this->assertSame([1, 2], [$visit['problems']['reported'], $visit['phones'][0]['waiting']]);
        $this->assertTrue(now()->equalTo($visit['phones'][0]['last_sync_at']));
        $this->assertCount(2, $data['points']);
        // Where a sample was taken, never where a person is.
        $this->assertArrayNotHasKey('latitude', $visit['phones'][0]);
    }

    public function test_a_batch_is_one_message_with_numbers_only(): void
    {
        $this->package()->assertOk();
        $this->live($this->manager, $this->researcher, $this->viewer, $stranger = $this->newcomer());
        $this->actAs($this->researcher);
        $this->sync([$this->item('visit', ['action' => 'start', 'at' => '2026-06-15T09:00:00Z']), ...array_map(fn (int $i) => $this->water(['unplanned_reason' => 'Secret place']), range(1, 40)), $this->item('note', ['kind' => 'note', 'body' => 'Secret'])])->assertOk();
        $told = $this->told();
        $this->assertCount(1, $told);
        [$message, $people] = $told[0];
        $this->assertSame(['id', 'type', 'version'], array_keys($message));
        $this->assertSame([$this->visitId, 'bulk'], [$message['id'], $message['type']]);
        // The visit is not finished, so the viewer hears nothing; neither does somebody outside the project.
        $this->assertSame([$this->manager->id, $this->researcher->id], $people);
        $this->assertNotContains($stranger->id, $people);
    }

    public function test_a_removed_member_hears_nothing(): void
    {
        $this->by($this->manager)->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertSuccessful();
        $this->live($this->manager, $this->researcher);
        $this->ask('POST', "/visits/{$this->visitId}/start")->assertOk();
        $this->assertSame([[$this->manager->id]], array_column($this->told(), 1));
    }

    public function test_refused_work_says_nothing_about_the_visit(): void
    {
        $this->live($this->manager);
        $this->actAs($this->researcher);
        $this->ask('POST', "/visits/{$this->visitId}/pause")->assertConflict();
        $this->assertSame([], $this->told());
    }

    public function test_open_problems_are_kept_for_the_monitor(): void
    {
        $this->start();
        $this->saved($this->water(['latitude' => 23.9]));
        $this->assertSame(1, FieldValidationResult::query()->where('rule', 'far_from_site')->count());
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'Boat broke', 'mark' => 'problem'], $note = (string) Str::uuid()));
        $id = FieldNote::query()->sole()->id;
        $this->by($this->manager)->ask('POST', "/visits/{$this->visitId}/notes", ['uuid' => (string) Str::uuid(), 'kind' => 'comment', 'parent' => $note, 'body' => 'Take the other one'])->assertOk();
        $this->ask('PUT', "/visits/{$this->visitId}/notes/{$id}/closed", ['closed' => true])->assertOk();
        $this->ask('GET', "{$this->path}/field-monitor")->assertJsonPath('data.visits.0.problems.reported', 0);
    }
}
