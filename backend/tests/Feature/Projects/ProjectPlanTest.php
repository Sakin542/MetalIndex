<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Creating, listing and planning: codes, conflicts, objectives, study area, people and timeline. */
class ProjectPlanTest extends ProjectTestCase
{
    /** One degree at the equator, counter-clockwise. */
    private const SQUARE = [[0, 0], [1, 0], [1, 1], [0, 1], [0, 0]];

    public function test_a_draft_needs_only_a_title_and_gets_the_next_code_of_the_year(): void
    {
        $this->travelTo('2026-06-01');
        $this->actAs($this->manager);
        $new = fn (array $values = []) => $this->ask('POST', '/projects', ['name' => 'X', ...$values])->assertCreated();
        $new()->assertJsonPath('data.project_code', 'MI-2026-001')->assertJsonPath('data.status', 'draft')->assertJsonPath('data.my_role', 'manager')->assertJsonPath('data.managers.0.id', $this->manager->id);
        $second = $new()->assertJsonPath('data.project_code', 'MI-2026-002')->json('data.id');
        $new(['project_code' => 'MI-2026-010']);
        $new(['project_code' => 'MI-2026-SPECIAL']);
        $new()->assertJsonPath('data.project_code', 'MI-2026-011');
        $this->ask('POST', '/projects', ['name' => 'X', 'project_code' => 'MI-2026-010'])->assertUnprocessable()->assertJsonValidationErrors('project_code');
        $this->ask('POST', "/projects/{$second}/archive", ['reason' => 'x'])->assertOk();
        $new()->assertJsonPath('data.project_code', 'MI-2026-012');
        $this->ask('POST', '/projects', ['name' => 'X', 'status' => 'active'])->assertCreated()->assertJsonPath('data.status', 'draft');

        // The year is the one where the organization is.
        $this->org->settings()->updateOrCreate(['key' => 'timezone'], ['value' => 'Asia/Dhaka']);
        \App\Support\Tenancy\TenantCache::forget('settings');
        $this->travelTo(Carbon::parse('2026-12-31 20:00:00', 'UTC'));
        $new()->assertJsonPath('data.project_code', 'MI-2027-001');
    }

    public function test_every_detail_is_saved_and_can_be_filtered(): void
    {
        $this->actAs($this->manager);
        [$lead, $cadmium] = DB::table('heavy_metals')->whereIn('symbol', ['Pb', 'Cd'])->orderByDesc('symbol')->pluck('id')->all();
        $values = ['summary' => 'Short', 'description' => 'Long', 'research_type' => 'monitoring', 'environments' => ['soil', 'groundwater'], 'target_metals' => [$lead], 'start_date' => '2027-01-01', 'end_date' => '2027-06-30',
            'funding_source' => 'Ministry', 'grant_number' => 'G-1', 'keywords' => ['Tannery', 'Savar']];
        $id = $this->draft($values);
        $this->assertEquals($values, array_intersect_key($this->ask('GET', "/projects/{$id}")->json('data'), $values));

        foreach (['status=draft', 'research_type=monitoring', 'environment=soil', "metal_id={$lead}", "manager_id={$this->manager->id}&status=draft", 'from=2027-06-30', 'search=tannery', 'search=MI-', 'mine=1&status=draft'] as $filter) {
            $this->assertSame([$id], array_column($this->ask('GET', "/projects?{$filter}")->assertOk()->json('data'), 'id'), $filter);
        }
        foreach (['environment=sediment', "metal_id={$cadmium}", "manager_id={$this->viewer->id}", 'from=2027-07-01', 'to=2025-12-31', 'search=nothing', 'search=%25'] as $filter) {
            $this->ask('GET', "/projects?{$filter}")->assertOk()->assertJsonCount(0, 'data');
        }
        $this->assertSame(['New study', 'River study'], array_column($this->ask('GET', '/projects?sort=name')->json('data'), 'name'));
        $this->assertSame(['River study', 'New study'], array_column($this->ask('GET', '/projects?sort=name&direction=desc')->json('data'), 'name'));
        $this->ask('GET', '/projects?sort=organization_id')->assertUnprocessable();
        $this->ask('GET', '/projects?per_page=1&page=2')->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2);
        $csv = $this->ask('GET', '/projects/export?status=draft')->assertOk()->streamedContent();
        $this->assertStringContainsString('Tannery; Savar', $csv);
        $this->assertStringNotContainsString('River study', $csv);

        // "My projects" of the Owner, who sees them all.
        $this->actAs($this->owner);
        $this->ask('GET', '/projects')->assertJsonCount(2, 'data');
        $this->ask('GET', '/projects?mine=1')->assertJsonCount(0, 'data');
    }

    public function test_the_list_asks_the_database_the_same_number_of_times_for_more_projects(): void
    {
        $this->actAs($this->manager);
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ask('GET', '/projects?per_page=50')->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $one = $count();
        foreach (range(1, 5) as $i) {
            $this->draft(['name' => "P{$i}"]);
        }
        $this->assertSame($one, $count());
    }

    public function test_wrong_details_are_refused(): void
    {
        $this->actAs($this->manager);
        foreach ([
            'end_date' => ['start_date' => '2026-02-01', 'end_date' => '2026-01-31'], 'start_date' => ['start_date' => '31/12/2026'], 'research_type' => ['research_type' => 'magic'],
            'environments.0' => ['environments' => ['air']], 'target_metals.0' => ['target_metals' => [999999]], 'keywords' => ['keywords' => array_map(strval(...), range(1, 21))],
        ] as $field => $values) {
            $this->ask('POST', '/projects', ['name' => 'X', ...$values])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->ask('PUT', $this->path, ['end_date' => '2025-12-31', 'version' => $this->version()])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->ask('PUT', $this->path, ['name' => null, 'version' => $this->version()])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_a_change_made_in_the_meantime_is_not_overwritten(): void
    {
        $this->actAs($this->manager);
        $opened = $this->ask('GET', $this->path)->json('data');
        $this->ask('PUT', $this->path, ['summary' => 'First', 'version' => $opened['version']])->assertOk()->assertJsonPath('data.version', $opened['version'] + 1);
        $this->ask('PUT', $this->path, ['summary' => 'Second', 'version' => $opened['version']])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->ask('PUT', $this->path, ['summary' => 'Second'])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->ask('GET', $this->path)->assertJsonPath('data.summary', 'First');

        foreach (["objectives/{$this->objective->id}" => ['title' => 'x'], "milestones/{$this->milestone->id}" => ['title' => 'x'], 'study-area' => ['name' => 'x', 'country' => 'BD']] as $path => $body) {
            $this->ask('PUT', "{$this->path}/{$path}", [...$body, 'version' => 1])->assertOk()->assertJsonPath('data.version', 2);
            $this->ask('PUT', "{$this->path}/{$path}", [...$body, 'version' => 1])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        }
        $this->ask('PUT', "{$this->path}/study-area", ['name' => 'x', 'country' => 'BD', 'version' => null])->assertConflict();
    }

    public function test_progress_counts_achieved_objectives_that_were_not_dropped(): void
    {
        $this->actAs($this->manager);
        $progress = fn (int $id) => $this->ask('GET', "/projects/{$id}")->json('data.progress');
        $this->assertSame(['achieved' => 0, 'counted' => 0, 'dropped' => 0, 'percent' => null], $progress($this->draft()));

        foreach (['achieved', 'in_progress', 'dropped'] as $status) {
            ProjectObjective::factory()->create(['project_id' => $this->project->id, 'status' => $status]);
        }
        $this->assertSame(['achieved' => 1, 'counted' => 3, 'dropped' => 1, 'percent' => 33], $progress($this->project->id));
        ProjectObjective::query()->update(['status' => 'dropped']);
        $this->assertNull($progress($this->project->id)['percent']);
    }

    public function test_objectives_are_added_sorted_and_removed(): void
    {
        $this->actAs($this->manager);
        $second = $this->ask('POST', "{$this->path}/objectives", ['title' => 'Second', 'owner_id' => $this->researcher->id, 'target_date' => '2026-05-01', 'success_measure' => '30 sites'])
            ->assertCreated()->assertJsonPath('data.owner.name', $this->researcher->name)->assertJsonPath('data.position', 2)->json('data.id');
        $this->ask('POST', "{$this->path}/objectives", ['title' => 'x', 'owner_id' => $this->viewer->id])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->ask('POST', "{$this->path}/objectives", ['title' => 'x', 'owner_id' => $this->newcomer()->id])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->ask('PUT', "{$this->path}/objectives/order", ['ids' => [$second, $this->objective->id]])->assertOk()->assertJsonPath('data.0.id', $second);
        $this->ask('PUT', "{$this->path}/objectives/order", ['ids' => [$second]])->assertConflict();
        $this->ask('DELETE', "{$this->path}/objectives/{$second}")->assertOk();
        $this->assertSame(['objective_removed', 'objectives_reordered', 'objective_added'], array_column($this->ask('GET', "{$this->path}/activity")->json('data'), 'action'));
    }

    public function test_the_boundary_is_measured_on_the_surface_of_the_earth(): void
    {
        $this->actAs($this->manager);
        $save = fn (?array $boundary, int $version) => $this->ask('PUT', "{$this->path}/study-area", ['name' => 'Area', 'country' => 'BD', 'boundary' => $boundary, 'version' => $version]);
        $area = $save(['type' => 'Polygon', 'coordinates' => [self::SQUARE]], 1)->assertOk()->json('data.area_km2');
        $this->assertEqualsWithDelta(12363.6, $area, 1, 'One degree by one degree at the equator');

        $hole = [[0.25, 0.25], [0.75, 0.25], [0.75, 0.75], [0.25, 0.75], [0.25, 0.25]];
        $withHole = $save(['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'properties' => [], 'geometry' => ['type' => 'Polygon', 'coordinates' => [self::SQUARE, $hole]]]]], 2)->assertOk()->assertJsonPath('data.boundary.type', 'Polygon')->json('data.area_km2');
        $this->assertEqualsWithDelta(0.75 * $area, $withHole, 2);
        $far = array_map(fn ($p) => [$p[0] + 5, $p[1]], self::SQUARE);
        $this->assertEqualsWithDelta(2 * $area, $save(['type' => 'MultiPolygon', 'coordinates' => [[self::SQUARE], [$far]]], 3)->assertOk()->json('data.area_km2'), 0.01);

        // Left out: it stays. null: it goes.
        $this->ask('PUT', "{$this->path}/study-area", ['name' => 'Renamed', 'country' => 'BD', 'version' => 4])->assertOk()->assertJsonPath('data.boundary.type', 'MultiPolygon');
        $save(null, 5)->assertOk()->assertJsonPath('data.boundary', null)->assertJsonPath('data.area_km2', null);
    }

    #[DataProvider('brokenBoundaries')]
    public function test_a_broken_boundary_is_refused(array $boundary, string $why): void
    {
        $this->actAs($this->manager);
        $answer = $this->ask('PUT', "{$this->path}/study-area", ['name' => 'Area', 'country' => 'BD', 'boundary' => $boundary, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('boundary');
        $this->assertStringContainsString($why, $answer->json('errors.boundary.0'));
        $this->assertNull(DB::table('project_study_areas')->value('boundary'));
    }

    public static function brokenBoundaries(): array
    {
        $polygon = fn (array ...$rings) => ['type' => 'Polygon', 'coordinates' => $rings];
        $circle = array_map(fn (int $i) => [cos($i / 2000 * 2 * M_PI), sin($i / 2000 * 2 * M_PI)], range(0, 2000));
        $move = fn (float $by) => array_map(fn ($p) => [$p[0] + $by, $p[1] + $by], self::SQUARE);

        return [
            'a point' => [['type' => 'Point', 'coordinates' => [90, 23]], 'polygon'],
            'nothing' => [['type' => 'Polygon'], 'no coordinates'],
            'not closed' => [$polygon([[0, 0], [1, 0], [1, 1], [0, 1]]), 'not closed'],
            'too few points' => [$polygon([[0, 0], [1, 0], [0, 0]]), 'three corners'],
            'latitude first' => [$polygon([[23, 100], [24, 100], [24, 101], [23, 100]]), 'outside the Earth'],
            'text' => [$polygon([['0', '0'], [1, 0], [1, 1], ['0', '0']]), 'as numbers'],
            'bow tie' => [$polygon([[0, 0], [1, 1], [1, 0], [0, 1], [0, 0]]), 'crosses itself'],
            'spike' => [$polygon([[0, 0], [2, 0], [1, 0], [1, 1], [0, 0]]), 'crosses itself'],
            'no area' => [$polygon([[0, 0], [1, 0], [2, 0], [0, 0]]), 'area'],
            'too many points' => [$polygon([...$circle, $circle[0]]), 'too many points'],
            'hole outside' => [$polygon(self::SQUARE, $move(3.0)), 'hole'],
            'overlapping parts' => [['type' => 'MultiPolygon', 'coordinates' => [[self::SQUARE], [array_map(fn ($p) => [0.4 + $p[0] / 10, 0.4 + $p[1] / 10], self::SQUARE)]]], 'same place'],
            'two areas' => [['type' => 'FeatureCollection', 'features' => [['type' => 'Feature'], ['type' => 'Feature']]], 'exactly one'],
        ];
    }

    public function test_milestones_stay_inside_the_project_and_overdue_follows_the_time_zone(): void
    {
        $this->actAs($this->manager);
        $body = ['title' => 'Report', 'category' => 'reporting', 'start_date' => '2026-06-01', 'due_date' => '2026-06-10', 'owner_id' => $this->analyst->id];
        $id = $this->ask('POST', "{$this->path}/milestones", $body)->assertCreated()->json('data.id');
        $this->ask('POST', "{$this->path}/milestones", [...$body, 'due_date' => '2027-01-01'])->assertUnprocessable()->assertJsonValidationErrors('due_date');
        $this->ask('POST', "{$this->path}/milestones", [...$body, 'start_date' => '2025-12-31'])->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->ask('POST', "{$this->path}/milestones", [...$body, 'due_date' => '2026-05-01'])->assertUnprocessable()->assertJsonValidationErrors('due_date');

        $overdue = fn () => collect($this->ask('GET', "{$this->path}/milestones")->json('data'))->firstWhere('id', $id)['is_overdue'];
        $this->travelTo(Carbon::parse('2026-06-10 19:00:00', 'UTC')); // the 11th in Dhaka
        $this->assertFalse($overdue());
        $this->org->settings()->updateOrCreate(['key' => 'timezone'], ['value' => 'Asia/Dhaka']);
        \App\Support\Tenancy\TenantCache::forget('settings');
        $this->assertTrue($overdue());
        $this->ask('PUT', "{$this->path}/milestones/{$id}/status", ['status' => 'done'])->assertOk();
        $this->assertFalse($overdue());
    }

    public function test_new_project_dates_first_show_the_milestones_that_would_move(): void
    {
        $this->actAs($this->manager);
        $body = ['start_date' => '2026-02-15', 'version' => $this->version()];
        $this->ask('PUT', $this->path, $body)->assertConflict()->assertJsonPath('code', 'milestones_outside_dates')
            ->assertJsonPath('data.milestones.0.id', $this->milestone->id)->assertJsonPath('data.milestones.0.new_start_date', '2026-02-15')->assertJsonPath('data.milestones.0.new_due_date', '2026-03-01');
        $this->assertSame('2026-01-01', Project::query()->findOrFail($this->project->id)->start_date->toDateString());
        $this->ask('PUT', $this->path, [...$body, 'adjust_milestones' => true])->assertOk()->assertJsonPath('data.start_date', '2026-02-15');
        $this->assertSame('2026-02-15', $this->milestone->refresh()->start_date->toDateString());
    }

    public function test_starter_milestones_fill_an_empty_timeline_once(): void
    {
        $this->actAs($this->manager);
        $id = $this->draft();
        $this->ask('POST', "/projects/{$id}/milestones/starter")->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->ask('PUT', "/projects/{$id}", ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'version' => 1])->assertOk();
        $rows = $this->ask('POST', "/projects/{$id}/milestones/starter")->assertOk()->assertJsonCount(5, 'data')->json('data');
        $this->assertSame(['planning', 'sampling', 'laboratory', 'analysis', 'reporting'], array_column($rows, 'category'));
        $this->assertSame(['2026-01-01', '2026-12-31'], [$rows[0]['start_date'], $rows[4]['due_date']]);
        $this->ask('POST', "/projects/{$id}/milestones/starter")->assertConflict();
    }

    public function test_people_have_one_role_each_and_an_active_manager_always_stays(): void
    {
        $this->actAs($this->manager);
        $path = "{$this->path}/members";
        $new = $this->newcomer();
        $this->ask('POST', $path, ['user_id' => $new->id, 'member_role' => 'researcher', 'responsibility' => 'Field work', 'joined_at' => '2026-02-01'])->assertCreated();
        $this->ask('POST', $path, ['user_id' => $new->id, 'member_role' => 'viewer'])->assertCreated();
        $this->assertSame(1, DB::table('project_user')->where(['project_id' => $this->project->id, 'user_id' => $new->id])->count());
        $row = collect($this->ask('GET', $path)->json('data'))->firstWhere('id', $new->id);
        $this->assertSame(['viewer', 'Field work', '2026-02-01'], [$row['member_role'], $row['responsibility'], $row['joined_at']]);

        $foreigner = $this->user();
        $this->member(organization: \App\Models\Organization::factory()->create(), user: $foreigner);
        $this->ask('POST', $path, ['user_id' => $foreigner->id, 'member_role' => 'viewer'])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->ask('POST', $path, ['user_id' => $this->viewer->id, 'member_role' => 'manager'])->assertUnprocessable()->assertJsonValidationErrors('member_role');

        // A suspended second manager does not count.
        $this->ask('POST', $path, ['user_id' => $new->id, 'member_role' => 'manager'])->assertCreated();
        DB::table('organization_members')->where(['organization_id' => $this->org->id, 'user_id' => $new->id])->update(['status' => 'suspended']);
        $this->ask('DELETE', "{$path}/{$this->manager->id}")->assertUnprocessable();
        $this->ask('POST', $path, ['user_id' => $this->manager->id, 'member_role' => 'viewer'])->assertUnprocessable();
        DB::table('organization_members')->where(['organization_id' => $this->org->id, 'user_id' => $new->id])->update(['status' => 'active']);
        $this->ask('DELETE', "{$path}/{$this->manager->id}")->assertOk();
        $this->ask('GET', $this->path)->assertNotFound();
        $this->assertSame($new->id, (int) DB::table('projects')->where('id', $this->project->id)->value('project_manager_id'));
    }

    public function test_leaving_ends_access_and_keeps_the_work_and_the_name(): void
    {
        $this->objective->update(['owner_id' => $this->researcher->id, 'status' => 'achieved']);
        $this->actAs($this->manager);
        $this->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertOk();
        $this->ask('GET', "{$this->path}/objectives")->assertJsonPath('data.0.owner.name', $this->researcher->name);
        $this->ask('PUT', "{$this->path}/objectives/{$this->objective->id}", ['title' => 'Still theirs', 'owner_id' => $this->researcher->id, 'version' => 2])->assertOk();
        $this->actAs($this->researcher);
        $this->ask('GET', $this->path)->assertNotFound();

        // Removed from the organization: no access, and the Owner names somebody new, even when the project is closed.
        $this->setStatus('completed');
        $member = \App\Models\OrganizationMember::query()->where('user_id', $this->manager->id)->firstOrFail();
        $this->actAs($this->owner);
        $this->ask('DELETE', "/organizations/{$this->org->id}/members/{$member->id}", ['reason' => 'Left'])->assertOk();
        $this->ask('GET', $this->path)->assertOk()->assertJsonPath('data.has_active_manager', false);
        $new = $this->newcomer();
        $this->ask('POST', "{$this->path}/members", ['user_id' => $new->id, 'member_role' => 'manager'])->assertCreated();
        $this->actAs($this->manager);
        $this->ask('GET', $this->path)->assertNotFound();
        $this->actAs($new);
        $this->ask('POST', "{$this->path}/status", ['status' => 'active', 'reason' => 'New manager'])->assertOk();
    }

    public function test_a_duplicate_takes_the_setup_and_nothing_else(): void
    {
        $this->project->update(['summary' => 'Same', 'keywords' => ['lead'], 'research_type' => 'monitoring']);
        $this->objective->update(['status' => 'achieved', 'owner_id' => $this->researcher->id, 'success_measure' => '10 sites']);
        $this->sample();
        $this->actAs($this->manager);
        $copy = $this->ask('POST', "{$this->path}/duplicate")->assertCreated()->json('data');
        $this->assertSame(['River study (copy)', 'draft', 'Same', ['lead'], 'monitoring', null, 1], [$copy['name'], $copy['status'], $copy['summary'], $copy['keywords'], $copy['research_type'], $copy['start_date'], $copy['members_count']]);
        $this->assertNotSame($this->project->project_code, $copy['project_code']);
        $this->assertSame([$this->objective->title, 'not_started', null, '10 sites'], [$copy['objectives'][0]['title'], $copy['objectives'][0]['status'], $copy['objectives'][0]['owner'], $copy['objectives'][0]['success_measure']]);
        $this->assertNotNull($copy['study_area']);
        $this->assertSame(0, $copy['milestones_count']['total']);
        $this->assertSame(0, DB::table('samples')->where('project_id', $copy['id'])->count());
        $this->ask('GET', $this->path)->assertJsonPath('data.objectives.0.status', 'achieved');
    }
}
