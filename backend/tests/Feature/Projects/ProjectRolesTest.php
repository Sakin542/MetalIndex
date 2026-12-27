<?php

namespace Tests\Feature\Projects;

use App\Enums\OrganizationRole;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Who may do what in a project, and who does not even learn that it exists. */
class ProjectRolesTest extends ProjectTestCase
{
    /** Every request that changes a project, with a body that would work for its manager. */
    private function changes(): array
    {
        return [
            ['PUT', '', ['name' => 'Changed', 'version' => $this->version()]],
            ['POST', '/status', ['status' => 'on_hold', 'reason' => 'x']],
            ['POST', '/archive', ['reason' => 'x']],
            ['POST', '/restore', []],
            ['DELETE', '', ['code' => $this->project->project_code]],
            ['POST', '/objectives', ['title' => 'New']],
            ['PUT', '/objectives/order', ['ids' => [$this->objective->id]]],
            ['PUT', "/objectives/{$this->objective->id}", ['title' => 'x', 'version' => 1]],
            ['PUT', "/objectives/{$this->objective->id}/status", ['status' => 'achieved']],
            ['DELETE', "/objectives/{$this->objective->id}", []],
            ['PUT', '/study-area', ['name' => 'x', 'country' => 'BD', 'version' => 1]],
            ['POST', '/milestones', ['title' => 'x', 'category' => 'planning', 'start_date' => '2026-02-01', 'due_date' => '2026-02-02']],
            ['POST', '/milestones/starter', []],
            ['PUT', "/milestones/{$this->milestone->id}", ['title' => 'x', 'version' => 1]],
            ['PUT', "/milestones/{$this->milestone->id}/status", ['status' => 'done']],
            ['DELETE', "/milestones/{$this->milestone->id}", []],
            ['POST', '/members', ['user_id' => $this->viewer->id, 'member_role' => 'researcher']],
            ['DELETE', "/members/{$this->viewer->id}", []],
        ];
    }

    private const READS = ['', '/objectives', '/study-area', '/milestones', '/members', '/activity'];

    private function snapshot(): array
    {
        return array_map(fn (string $table) => DB::table($table)->orderBy('id')->get()->all(), ['projects', 'project_user', 'project_objectives', 'project_study_areas', 'project_milestones', 'activity_logs']);
    }

    #[DataProvider('lookers')]
    public function test_other_members_see_the_plan_but_cannot_change_it(string $who): void
    {
        $before = $this->snapshot();
        $this->actAs($this->{$who});
        foreach (self::READS as $path) {
            $this->ask('GET', $this->path.$path)->assertOk();
        }
        $can = $this->ask('GET', $this->path)->json('data.can');
        foreach ($this->changes() as [$method, $path, $body]) {
            $this->ask($method, $this->path.$path, $body)->assertForbidden();
        }
        $this->assertSame([], array_diff(array_keys(array_filter($can)), ['add_sites']), 'No button is offered.');
        $this->assertEquals($before, $this->snapshot());
    }

    public static function lookers(): array
    {
        return ['researcher' => ['researcher'], 'analyst' => ['analyst'], 'viewer' => ['viewer'], 'reviewer' => ['reviewer']];
    }

    public function test_the_manager_can_do_everything(): void
    {
        $this->actAs($this->manager);
        foreach (self::READS as $path) {
            $this->ask('GET', $this->path.$path)->assertOk();
        }
        $this->ask('GET', "{$this->path}/candidates")->assertOk();
        // These depend on the status or on what is there: ProjectStatusTest, ProjectPlanTest.
        foreach (array_filter($this->changes(), fn (array $c) => ! in_array($c[1], ['/archive', '/restore', '/milestones/starter', '/objectives/order', "/objectives/{$this->objective->id}/status", "/milestones/{$this->milestone->id}/status"], true) && $c[0] !== 'DELETE') as [$method, $path, $body]) {
            $this->assertContains($this->ask($method, $this->path.$path, $body)->status(), [200, 201], "{$method} {$path}");
        }
    }

    public function test_people_outside_the_project_get_404_for_everything(): void
    {
        $outsider = $this->newcomer();
        $missing = $this->actAs($outsider) ?? $this->ask('GET', '/projects/999999')->assertNotFound()->json();
        foreach ([...array_map(fn ($p) => ['GET', $p, []], [...self::READS, '/candidates', '/progress']), ...$this->changes(), ['POST', '/duplicate', []]] as [$method, $path, $body]) {
            $this->assertSame($missing, $this->ask($method, $this->path.$path, $body)->assertNotFound()->json(), "{$method} {$path}");
        }
        $this->ask('GET', '/projects')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_objectives_and_milestones_of_another_project_are_not_found(): void
    {
        $this->actAs($this->manager);
        $other = Project::query()->findOrFail($this->draft());
        $objective = ProjectObjective::factory()->create(['project_id' => $other->id]);
        $milestone = ProjectMilestone::factory()->create(['project_id' => $other->id]);
        $this->ask('PUT', "{$this->path}/objectives/{$objective->id}", ['title' => 'x', 'version' => 1])->assertNotFound();
        $this->ask('DELETE', "{$this->path}/milestones/{$milestone->id}")->assertNotFound();
        $this->ask('PUT', "{$this->path}/objectives/order", ['ids' => [$objective->id]])->assertConflict();
    }

    public function test_researchers_and_analysts_report_what_they_own(): void
    {
        $objective = "{$this->path}/objectives/{$this->objective->id}/status";
        $milestone = "{$this->path}/milestones/{$this->milestone->id}/status";

        $this->objective->update(['owner_id' => $this->researcher->id]);
        $this->milestone->update(['owner_id' => $this->researcher->id]);
        $this->actAs($this->researcher);
        $this->ask('GET', "{$this->path}/objectives")->assertJsonPath('data.0.can.report', true);
        $this->ask('PUT', $objective, ['status' => 'achieved'])->assertOk()->assertJsonPath('data.status', 'achieved');
        $this->ask('PUT', $milestone, ['status' => 'done'])->assertOk();
        $this->ask('PUT', substr($objective, 0, -7), ['title' => 'x', 'version' => 2])->assertForbidden();
        $this->ask('PUT', $objective, ['status' => 'overdue'])->assertUnprocessable();

        $this->milestone->refresh()->update(['owner_id' => $this->analyst->id]);
        $this->ask('PUT', $milestone, ['status' => 'planned'])->assertForbidden();
        $this->actAs($this->analyst);
        $this->ask('PUT', $milestone, ['status' => 'in_progress'])->assertOk();
        $this->ask('PUT', $objective, ['status' => 'dropped'])->assertForbidden();

        // Somebody who became a viewer reports nothing any more.
        $this->project->members()->updateExistingPivot($this->analyst->id, ['member_role' => 'viewer']);
        $this->ask('PUT', $milestone, ['status' => 'done'])->assertForbidden();
    }

    public function test_only_people_with_the_permission_create_and_duplicate(): void
    {
        foreach (['researcher', 'analyst', 'viewer', 'reviewer'] as $who) {
            $this->actAs($this->{$who});
            $this->ask('GET', '/projects')->assertJsonPath('meta.can_create', false);
            $this->ask('POST', '/projects', [])->assertForbidden();
            $this->ask('POST', "{$this->path}/duplicate")->assertForbidden();
            $this->ask('POST', '/projects/import', ['projects' => [['id' => 'a', 'name' => 'x']]])->assertForbidden();
        }
        $this->actAs($this->manager);
        $this->ask('POST', '/projects', [])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_owners_and_organization_admins_see_every_project_and_only_name_its_manager(): void
    {
        $admin = $this->newcomer($this->user(), OrganizationRole::Admin);
        $new = $this->newcomer();
        foreach ([$this->owner, $admin] as $who) {
            $this->actAs($who);
            $this->ask('GET', '/projects')->assertJsonCount(1, 'data');
            foreach (self::READS as $path) {
                $this->ask('GET', $this->path.$path)->assertOk();
            }
            foreach ($this->changes() as [$method, $path, $body]) {
                $this->ask($method, $this->path.$path, $body)->assertForbidden();
            }
            $this->ask('GET', $this->path)->assertJsonPath('data.can.name_manager', true)->assertJsonPath('data.can.update', false);
        }
        $this->ask('GET', "{$this->path}/candidates")->assertOk()->assertJsonFragment(['id' => $new->id]);
        $this->ask('POST', "{$this->path}/members", ['user_id' => $new->id, 'member_role' => 'manager'])->assertCreated();
        $this->actAs($new);
        $this->ask('PUT', $this->path, ['name' => 'Taken over', 'version' => $this->version()])->assertOk();
    }

    public function test_a_closed_project_whose_managers_have_gone_can_still_get_one(): void
    {
        $this->project->forceFill(['status' => 'completed'])->save();
        $this->actAs($this->owner);
        $this->ask('GET', $this->path)->assertJsonPath('data.can.name_manager', false);
        DB::table('organization_members')->where(['organization_id' => $this->org->id, 'user_id' => $this->manager->id])->update(['status' => 'suspended']);
        $this->ask('GET', $this->path)->assertJsonPath('data.has_active_manager', false)->assertJsonPath('data.can.name_manager', true);
        $this->ask('POST', "{$this->path}/members", ['user_id' => $this->newcomer()->id, 'member_role' => 'manager'])->assertCreated();
        $this->ask('GET', $this->path)->assertJsonPath('data.can.name_manager', false);
    }

    public function test_the_activity_shows_who_changed_what_without_private_details(): void
    {
        $this->actAs($this->manager);
        $this->ask('PUT', $this->path, ['name' => 'Renamed', 'version' => $this->version()])->assertOk();
        $entry = $this->ask('GET', "{$this->path}/activity")->assertOk()->json('data.0');
        $this->assertSame([$this->manager->name, 'project_updated', ['name' => 'River study'], ['name' => 'Renamed']], [$entry['user'], $entry['action'], $entry['old_values'], $entry['new_values']]);
        $this->assertArrayNotHasKey('ip_address', $entry);
        $this->assertNotNull(ActivityLog::query()->latest('id')->value('ip_address'));
    }
}
