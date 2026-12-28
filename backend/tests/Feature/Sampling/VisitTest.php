<?php

namespace Tests\Feature\Sampling;

use App\Models\SamplingVisit;
use Illuminate\Support\Carbon;

/** The schedule: repeated visits, moving them, reports, overdue and warnings. */
class VisitTest extends SamplingTestCase
{
    private const SEASONS = [['name' => 'Pre-monsoon', 'from' => '03-01', 'to' => '05-31'], ['name' => 'Monsoon', 'from' => '06-01', 'to' => '09-30'], ['name' => 'Post-monsoon', 'from' => '10-01', 'to' => '11-30']];

    private function move(int $plan, array $visit, array $values)
    {
        return $this->ask('PUT', "/sampling-plans/{$plan}/visits/{$visit['id']}", ['start_date' => $visit['start_date'], 'end_date' => $visit['end_date'], 'version' => $visit['version'], ...$values]);
    }

    private function days(int $plan): array
    {
        return array_column($this->ask('GET', "/sampling-plans/{$plan}/visits")->assertOk()->json('data'), 'start_date');
    }

    public function test_visits_are_repeated_with_their_team_points_and_equipment(): void
    {
        $id = $this->approved();
        $points = array_column($this->points($id), 'id');
        $visits = $this->visits($id, ['start_date' => '2026-01-31', 'end_date' => '2026-02-01', 'every' => 'monthly', 'count' => 3, 'members' => [$this->researcher->id, $this->analyst->id], 'leader_id' => $this->researcher->id, 'point_ids' => [$points[0], $points[1]], 'equipment' => ['Auger', 'GPS'], 'notes' => 'Bring ice']);
        $this->assertSame([['2026-01-31', '2026-02-01'], ['2026-02-28', '2026-03-01'], ['2026-03-31', '2026-04-01']], array_map(fn ($v) => [$v['start_date'], $v['end_date']], $visits));
        $this->assertSame([[$points[0], $points[1]], ['Auger', 'GPS'], 'Bring ice', true, 'planned'], [$visits[2]['point_ids'], $visits[2]['equipment'], $visits[2]['notes'], $visits[2]['repeated'], $visits[2]['status']]);
        $this->assertSame([true, false], array_column(collect($visits[2]['team'])->sortByDesc('is_leader')->values()->all(), 'is_leader'));

        $seasonal = $this->visits($id, ['start_date' => '2026-03-10', 'end_date' => '2026-03-10', 'every' => 'seasonal', 'count' => 4, 'seasons' => self::SEASONS]);
        $this->assertSame([['2026-03-10', 'Pre-monsoon'], ['2026-06-10', 'Monsoon'], ['2026-10-10', 'Post-monsoon'], ['2027-03-10', 'Pre-monsoon']], array_map(fn ($v) => [$v['start_date'], $v['season']], $seasonal));
        $this->ask('GET', "/sampling-plans/{$id}")->assertJsonPath('data.seasons.1.name', 'Monsoon');

        $rejected = $this->plan()['id'];
        foreach ([
            'end_date' => ['end_date' => '2026-06-09'], 'members' => ['members' => [$this->newcomer()->id]], 'leader_id' => ['leader_id' => $this->researcher->id], 'point_ids' => ['point_ids' => [999999]],
            'seasons' => ['every' => 'seasonal', 'count' => 2], 'until' => ['every' => 'weekly', 'until' => '2026-06-01'], 'seasons.0.from' => ['seasons' => [['name' => 'x', 'from' => '13-01', 'to' => '02-29']]], 'start_date' => ['start_date' => '2026-02-29'],
        ] as $field => $values) {
            $this->ask('POST', "/sampling-plans/{$rejected}/visits", ['start_date' => '2026-06-10', 'end_date' => '2026-06-11', ...$values])->assertUnprocessable()->assertJsonValidationErrors([$field]);
        }
        $this->ask('POST', "/sampling-plans/{$rejected}/visits", ['start_date' => '2026-06-10', 'end_date' => '2026-06-11', 'every' => 'weekly', 'until' => '2090-01-01'])->assertUnprocessable();
        $this->assertSame([], $this->days($rejected));
    }

    public function test_moving_a_repeated_visit_asks_which_ones(): void
    {
        $id = $this->approved();
        $visits = $this->visits($id, ['start_date' => '2026-01-05', 'end_date' => '2026-01-06', 'every' => 'weekly', 'count' => 4]);
        $to = ['start_date' => '2026-01-14', 'end_date' => '2026-01-14'];
        $this->move($id, $visits[1], $to)->assertConflict()->assertJsonPath('code', 'choose_scope')->assertJsonPath('data.later', 2);
        // Notes alone need no answer.
        $visits[1] = $this->move($id, $visits[1], ['notes' => 'x'])->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $visits[1] = $this->move($id, $visits[1], [...$to, 'scope' => 'one'])->assertOk()->json('data.0');
        $this->assertSame(['2026-01-05', '2026-01-14', '2026-01-19', '2026-01-26'], $this->days($id));
        $this->move($id, $visits[1], ['start_date' => '2026-01-15', 'end_date' => '2026-01-16', 'scope' => 'following'])->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(['2026-01-05', '2026-01-15', '2026-01-22', '2026-01-29'], $this->days($id));
        $this->move($id, $visits[1], $to)->assertConflict()->assertJsonPath('code', 'edit_conflict');
    }

    public function test_a_report_needs_a_reason_when_nothing_was_sampled(): void
    {
        $id = $this->approved();
        $visit = $this->visits($id)[0];
        $report = fn (array $body) => $this->ask('PUT', "/sampling-plans/{$id}/visits/{$visit['id']}/status", ['version' => SamplingVisit::query()->find($visit['id'])->version, ...$body]);
        foreach (['missed', 'cancelled'] as $status) {
            $report(['status' => $status])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
            $report(['status' => $status, 'reason' => 'Flood'])->assertOk()->assertJsonPath('data.status_reason', 'Flood');
        }
        $this->move($id, [...$visit, 'version' => SamplingVisit::query()->find($visit['id'])->version], ['start_date' => '2026-06-12', 'end_date' => '2026-06-12'])->assertConflict();
        $report(['status' => 'overdue'])->assertUnprocessable();
        $report(['status' => 'completed', 'notes' => 'All done'])->assertOk()->assertJsonPath('data.status_reason', null)->assertJsonPath('data.notes', 'All done');
        $this->ask('POST', "/sampling-plans/{$id}/archive")->assertOk();
        $report(['status' => 'planned'])->assertConflict();
    }

    public function test_overdue_follows_the_time_zone_of_the_organization_and_is_not_a_status(): void
    {
        $id = $this->approved();
        $visit = $this->visits($id)[0]; // until 11 June
        $overdue = fn () => [$this->ask('GET', "/sampling-plans/{$id}/visits")->json('data.0.overdue'), $this->ask('GET', '/sampling-visits?status=overdue')->json('meta.total')];
        // 20:00 in London on 11 June is already 02:00 on the 12th in Dhaka.
        Carbon::setTestNow(Carbon::parse('2026-06-11 20:00:00', 'UTC'));
        $this->assertSame([false, 0], $overdue());
        $this->timezone('Asia/Dhaka');
        $this->assertSame([true, 1], $overdue());
        $this->assertSame('planned', SamplingVisit::query()->find($visit['id'])->status->value);
        $this->ask('PUT', "/sampling-plans/{$id}/visits/{$visit['id']}/status", ['version' => 1, 'status' => 'completed'])->assertOk();
        $this->assertSame([false, 0], $overdue());
        Carbon::setTestNow();
    }

    public function test_warnings_for_days_outside_the_project_and_people_with_two_visits(): void
    {
        $id = $this->approved();
        $other = $this->approved(['name' => 'Wells']);
        $this->visits($id, ['members' => [$this->researcher->id]]);
        $second = $this->visits($other, ['start_date' => '2026-06-11', 'end_date' => '2026-06-12', 'members' => [$this->researcher->id]])[0];
        $this->assertSame(["{$this->researcher->name} has another visit on the same day (Baseline)."], $second['warnings']);
        $this->assertSame([], $this->visits($other, ['start_date' => '2026-06-13', 'end_date' => '2026-06-13', 'members' => [$this->researcher->id]])[0]['warnings']);
        $this->assertSame(['Before the project starts on 2026-01-01.'], $this->visits($id, ['start_date' => '2025-12-31', 'end_date' => '2026-01-01'])[0]['warnings']);
        $this->assertSame(['After the project ends on 2026-12-31.'], $this->visits($id, ['start_date' => '2026-12-31', 'end_date' => '2027-01-01'])[0]['warnings']);

        $this->ask('GET', '/sampling-visits?from=2026-06-11&to=2026-06-11')->assertJsonPath('meta.total', 2);
        $this->actAs($this->researcher);
        $this->ask('GET', '/sampling-visits?mine=1')->assertJsonPath('meta.total', 3);
    }
}
