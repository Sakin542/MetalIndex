<?php

namespace Tests\Feature\Custody;

use App\Enums\UserRole;
use App\Models\CustodyEvent;
use App\Models\CustodyExport;
use App\Models\CustodyProblem;
use App\Models\Sample;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The history, its check, what was found, the boards and the files. */
class HistoryTest extends CustodyTestCase
{
    public function test_a_change_in_the_database_is_found(): void
    {
        [$a] = $this->bottles();
        $this->by($this->researcher)->custody($a, 'checked', ['condition' => 'good'])->assertCreated();
        $this->custody($a, 'checked', ['note' => 'second'])->assertCreated();
        $sample = $this->box1($a)->sample_id;
        $this->ask('GET', "/samples/{$sample}/custody/verify")->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.containers.0.entries', 3);
        $event = CustodyEvent::query()->where('sample_container_id', $a)->where('sequence', 2)->firstOrFail();
        try {
            $event->fill(['note' => 'other'])->save();
            $this->fail('An entry was changed.');
        } catch (LogicException|\RuntimeException) {
        }
        DB::table('custody_events')->where('id', $event->id)->update(['note' => 'other']);
        $this->ask('GET', "/samples/{$sample}/custody/verify")->assertOk()->assertJsonPath('data.ok', false)->assertJsonPath('data.containers.0.sequence', 2);
        DB::table('custody_events')->where('id', $event->id)->update(['note' => null]);
        $this->ask('GET', "/samples/{$sample}/custody/verify")->assertJsonPath('data.ok', true);
        DB::table('custody_events')->where('sample_container_id', $a)->where('sequence', 3)->delete();
        $this->ask('GET', "/samples/{$sample}/custody/verify")->assertJsonPath('data.ok', false);
        foreach (['PUT', 'DELETE', 'PATCH'] as $method) {
            $this->assertContains($this->ask($method, "/custody-events/{$event->id}")->status(), [404, 405]);
        }
    }

    public function test_the_watcher_finds_what_nobody_writes_down(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a], ['planned_arrival_at' => now()->addHours(5)->toIso8601String()]);
        $this->artisan('metalindex:custody-watch')->assertOk();
        $this->assertSame(0, CustodyProblem::query()->whereIn('kind', ['late', 'not_accepted'])->count());
        $this->travel(25)->hours();
        $this->artisan('metalindex:custody-watch')->assertOk();
        $this->artisan('metalindex:custody-watch')->assertOk();
        $this->assertSame(['gap' => 1, 'late' => 1, 'not_accepted' => 1], CustodyProblem::query()->where('created_at', '>', now()->subHour())->get()->countBy(fn ($p) => $p->kind->value)->sortKeys()->all());
        $this->assertSame(2, $this->analyst->notifications()->where('type', 'custody_reminder')->count());
        $this->by($this->manager)->ask('GET', "{$this->path}/custody-board?show=late")->assertOk()->assertJsonPath('data.counts.late', 1)->assertJsonPath('data.rows.0.id', $sent['id']);
    }

    public function test_an_explained_problem_stays(): void
    {
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b]);
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk();
        $problem = CustodyProblem::query()->where('kind', 'missing')->firstOrFail();
        $this->by($this->researcher)->ask('POST', "/custody-problems/{$problem->id}/explain", ['explanation' => 'x', 'version' => 1])->assertForbidden();
        $this->by($this->another(UserRole::Researcher))->ask('POST', "/custody-problems/{$problem->id}/explain", ['explanation' => 'x', 'version' => 1])->assertNotFound();
        $this->by($this->manager)->ask('POST', "/custody-problems/{$problem->id}/explain", ['explanation' => 'Left in the office', 'version' => 1])->assertOk()->assertJsonPath('data.state', 'explained');
        $this->ask('POST', "/custody-problems/{$problem->id}/explain", ['explanation' => 'Again', 'version' => 2])->assertConflict();
        $this->ask('GET', "/samples/{$this->box1($a)->sample_id}/custody")->assertJsonPath('data.problems.0.explanation', 'Left in the office')->assertJsonPath('data.completeness.complete', true);
    }

    public function test_the_boards_count_what_their_lists_show(): void
    {
        [$a, $b, $c] = $this->bottles(3);
        $this->by($this->researcher)->custody($b, 'stored', ['storage_place_id' => $this->shelf($this->manager)->id])->assertCreated();
        $this->onTheWay([$a]);
        $this->by($this->manager);
        foreach (['to_send' => 1, 'in_storage' => 1, 'waiting' => 1, 'in_transit' => 0, 'problems' => 0, 'in_analysis' => 0, 'drafts' => 0] as $box => $n) {
            $this->ask('GET', "{$this->path}/custody-board?show={$box}")->assertOk()->assertJsonPath("data.counts.{$box}", $n)->assertJsonCount($n, 'data.rows');
        }
        $this->ask('GET', "{$this->path}/custody-board?show=in_storage&holder={$this->researcher->id}")->assertJsonCount(0, 'data.rows');
        $this->ask('GET', "{$this->path}/custody-board?sample_type=soil")->assertJsonPath('data.counts.waiting', 0);
        $this->ask('GET', '/me/custody')->assertOk()->assertJsonPath('data.held_count', 1); // the shelf
        $this->by($this->researcher)->ask('GET', '/me/custody')->assertJsonPath('data.held_count', 2)->assertJsonCount(1, 'data.sent');
        $this->by($this->analyst)->ask('GET', '/me/custody')->assertJsonCount(1, 'data.waiting');
        $this->by($this->another(UserRole::Researcher))->ask('GET', "{$this->path}/custody-board")->assertNotFound();
    }

    public function test_the_record_as_pdf_and_csv(): void
    {
        $this->researcher->forceFill(['name' => 'করিম রহমান'])->save();
        [$a] = $this->bottles();
        $transfer = $this->delivered([$a]);
        $this->by($this->researcher)->act('POST', "/transfers/{$transfer['id']}/pdf")->assertForbidden();
        $this->by($this->manager);
        foreach (["/transfers/{$transfer['id']}/pdf", "/samples/{$this->box1($a)->sample_id}/custody/pdf"] as $path) {
            $id = $this->act('POST', $path)->assertStatus(202)->json('data.id');
            $this->assertSame('completed', CustodyExport::query()->findOrFail($id)->status);
            $pdf = $this->ask('GET', "/custody-exports/{$id}/file")->assertOk()->streamedContent();
            $this->assertStringStartsWith('%PDF', $pdf);
        }
        $this->by($this->researcher)->ask('GET', "/custody-exports/{$id}/file")->assertForbidden();
        $this->by($this->another(UserRole::ProjectManager))->ask('GET', "/custody-exports/{$id}/file")->assertNotFound();
        $csv = $this->by($this->manager)->ask('GET', "/transfers/{$transfer['id']}/csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('করিম রহমান', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1); // header, sent, received
        $text = json_encode(app(\App\Services\Custody\CustodyFiles::class)->content(Sample::query()->findOrFail($this->box1($a)->sample_id), $this->manager), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Chain-of-custody record', $text);
        $this->assertDoesNotMatchRegularExpression('/legally|certified|ISO/i', $text);
    }

    public function test_the_people_of_a_laboratory_are_chosen_by_the_organization(): void
    {
        $other = $this->inLaboratory();
        $this->by($this->analyst)->act('POST', "/laboratories/{$other->id}/members", ['user_id' => $this->analyst->id])->assertNotFound(); // works in one laboratory only, so the others do not exist
        $this->act('POST', "/laboratories/{$this->laboratory->id}/members", ['user_id' => $this->manager->id])->assertForbidden();
        $this->by($this->manager)->act('POST', "/laboratories/{$other->id}/members", ['user_id' => $this->analyst->id])->assertForbidden();
        $this->by($this->owner())->act('POST', "/laboratories/{$other->id}/members", ['user_id' => $this->viewer->id])->assertStatus(422);
        $this->act('POST', "/laboratories/{$other->id}/members", ['user_id' => $this->analyst->id])->assertOk();

        [$a] = $this->bottles();
        $sent = $this->onTheWay([$a]);
        $this->by($this->analyst)->ask('GET', "/transfers/{$sent['id']}")->assertOk();
        $this->by($this->owner())->ask('DELETE', "/laboratories/{$this->laboratory->id}/members/{$this->analyst->id}")->assertOk();
        $this->liveIn('custody', $this->analyst, $this->manager);
        $this->by($this->researcher)->act('POST', "/transfers/{$sent['id']}/cancel", ['reason' => 'x'])->assertOk();
        $this->assertNotContains($this->analyst->id, array_merge(...array_column($this->sent(), 1)));
        $this->by($this->analyst)->ask('GET', "/transfers/{$sent['id']}")->assertNotFound();
    }

    public function test_the_last_event_is_the_same_moment_as_its_entry_in_every_time_zone(): void
    {
        $this->assertSame('Asia/Dhaka', config('app.timezone'));
        [$id] = $this->bottles();
        $this->by($this->researcher)->act('POST', "/containers/{$id}/custody-events", ['type' => 'moved', 'location' => 'Car 2'])->assertCreated();
        $moved = CustodyEvent::query()->where('sample_container_id', $id)->latest('id')->firstOrFail();
        $this->assertEquals($moved->occurred_at, $this->box1($id)->last_event_at);
        $this->assertEquals(now()->startOfSecond(), $this->box1($id)->last_event_at);
        // A correction works everything out again.
        $this->act('POST', "/custody-events/{$moved->id}/correct", ['note' => 'Wrong car', 'location' => 'Car 3'])->assertSuccessful();
        $this->assertSame('Car 3', $this->box1($id)->last_location);
        $this->assertEquals($moved->occurred_at, $this->box1($id)->last_event_at);
    }
}
