<?php

namespace Tests\Feature\Laboratory;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Instrument;
use App\Models\LaboratoryReminder;
use App\Models\Organization;
use App\Services\Laboratory\Instruments;
use App\Services\Live\LiveChannels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What open pages are told, who is told, and reminders. */
class LiveTest extends LaboratoryTestCase
{
    public function test_a_change_is_told_once_with_ids_only_to_people_who_may_see_it(): void
    {
        $i = $this->instrument(['remarks' => 'Secret']);
        $this->inLaboratory($elsewhere = $this->another(UserRole::LabAnalyst));
        $foreign = $this->member(OrganizationRole::Owner, Organization::factory()->create())->user;
        $this->fresh();
        $this->hear($this->analyst, $this->viewer, $elsewhere, $foreign);
        $this->by($this->head)->ask('PUT', "/instruments/{$i->id}/state", ['state' => 'out_of_service', 'reason' => 'Secret', 'version' => 1])->assertOk();
        $heard = $this->heard();
        $this->assertCount(1, $heard);
        $this->assertSame(['kind' => 'instrument', 'id' => $i->id, 'laboratory_id' => $this->laboratory->id, 'type' => 'state'], array_diff_key($heard[0][0], ['version' => 0]));
        $this->assertIsInt($heard[0][0]['version']);
        $this->assertEqualsCanonicalizing([$this->analyst->id, $this->viewer->id], $heard[0][1]);
    }

    public function test_every_part_says_that_it_changed(): void
    {
        $this->hear($this->head);
        $method = $this->approvedMethod();
        $this->authorizes($this->analyst, $method['id']);
        $this->ask('PUT', $this->lab(), ['phone' => '1', 'version' => $this->laboratory->refresh()->version])->assertOk();
        $this->ask('POST', $this->lab('/people'), ['name' => 'Helper', 'role' => 'analyst'])->assertCreated();
        $i = $this->instrument();
        $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'repair', 'text' => 'x'])->assertCreated();
        $body = $this->ask('POST', '/accreditation-bodies', ['name' => 'Board'])->json('data.id');
        $this->act('POST', $this->lab('/accreditations'), ['accreditation_body_id' => $body, 'standard' => 'x', 'certificate_number' => 'x'])->assertCreated();
        $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => 'L-1'])->assertCreated();
        $this->assertEqualsCanonicalizing(['method', 'authorization', 'laboratory', 'member', 'instrument', 'accreditation', 'report'], array_values(array_unique(array_column(array_column($this->heard(), 0), 'kind'))));
    }

    public function test_authorizations_and_draft_reports_are_told_inside_only(): void
    {
        $method = $this->approvedMethod();
        $this->hear($this->reader, $this->viewer, $this->manager);
        $this->authorizes($this->analyst, $method['id']);
        $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => 'L-1', 'project_id' => null])->assertCreated();
        $this->assertSame([[$this->reader->id], [$this->reader->id]], array_column($this->heard(), 1));
    }

    public function test_a_failed_save_sends_nothing(): void
    {
        $i = $this->instrument();
        $this->hear($this->head);
        $this->ask('PUT', "/instruments/{$i->id}/state", ['state' => 'retired', 'reason' => 'x', 'version' => 99])->assertConflict();
        $this->ask('POST', $this->lab('/people'), ['role' => 'analyst'])->assertUnprocessable();
        DB::beginTransaction();
        app(Instruments::class)->move($this->head, $i, \App\Enums\InstrumentStatus::InUse, 'x', 1);
        DB::rollBack();
        $this->assertSame([], $this->heard());
    }

    public function test_somebody_who_left_hears_nothing_more_and_cannot_listen(): void
    {
        $gone = $this->joins(\App\Enums\LaboratoryRole::Analyst);
        $this->inLaboratory($gone); // still works in another laboratory
        $this->fresh();
        $i = $this->instrument();
        $this->hear($gone);
        $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'repair', 'text' => 'x'])->assertCreated();
        $this->assertCount(1, $this->heard());
        $this->ask('POST', "/laboratory-people/{$this->memberId($gone)}/end", ['reason' => 'Left'])->assertOk();
        $this->fresh();
        $this->by($this->head)->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'repair', 'text' => 'y'])->assertCreated();
        $this->assertCount(1, $this->heard());
        $this->by($gone)->ask('GET', "/instruments/{$i->id}")->assertNotFound();

        $live = new LiveChannels;
        foreach (["private-laboratory.{$this->org->id}.{$this->head->id}", 'private-laboratory.999.'.$gone->id] as $channel) {
            $this->assertNull($live->authorize($gone, $channel, '1.1'));
        }
    }

    public function test_reminders_are_sent_once_also_when_the_job_runs_twice(): void
    {
        $i = $this->instrument(['calibration_interval_days' => 30, 'responsible_id' => $this->analyst->id]);
        $this->act('POST', "/instruments/{$i->id}/calibrations", ['kind' => 'calibration', 'done_on' => '2026-06-10', 'done_by' => 'x', 'result' => 'passed'])->assertCreated(); // due on 10 July
        $this->authorizes($this->analyst, $this->approvedMethod()['id'], ['valid_until' => '2026-07-20']);
        $told = fn () => $this->head->notifications()->where('type', 'laboratory_due')->count();
        $watch = function (string $day) {
            $this->travelTo(Carbon::parse($day, 'UTC'));
            $this->artisan('metalindex:laboratory-watch')->assertSuccessful();
            $this->artisan('metalindex:laboratory-watch')->assertSuccessful();
        };
        foreach ([['2026-06-09 04:00', 0], ['2026-06-14 04:00', 1], ['2026-06-20 04:00', 2], ['2026-07-10 04:00', 2], ['2026-07-11 04:00', 3], ['2026-07-21 04:00', 4], ['2026-07-25 04:00', 4]] as [$day, $n]) {
            $watch($day);
            $this->assertSame($n, $told(), $day);
        }
        $this->assertSame(4, LaboratoryReminder::query()->count());
        $this->assertSame(4, $this->analyst->notifications()->where('type', 'laboratory_due')->count()); // responsible, and the person who is authorized
        $this->assertSame(0, $this->viewer->notifications()->where('type', 'laboratory_due')->count());
    }

    /** The date is looked at when it is used, so a job that stopped lets nothing through. */
    public function test_without_the_job_nothing_that_ended_is_allowed(): void
    {
        $i = $this->instrument();
        Instrument::query()->whereKey($i->id)->toBase()->update(['next_calibration_date' => '2026-06-13']);
        $this->ask('PUT', "/instruments/{$i->id}/state", ['state' => 'in_use', 'reason' => 'x', 'version' => 1])->assertConflict()->assertJsonPath('code', 'calibration_late');
        $member = \App\Models\LaboratoryMember::query()->findOrFail($this->memberId($this->analyst));
        $member->forceFill(['ends_on' => '2026-06-13'])->save();
        $this->fresh();
        $this->by($this->analyst)->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'repair', 'text' => 'x'])->assertForbidden();
        $this->artisan('metalindex:laboratory-watch')->assertSuccessful();
        $this->assertNotNull($member->refresh()->ended_at);
    }
}
