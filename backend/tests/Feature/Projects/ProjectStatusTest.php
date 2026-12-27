<?php

namespace Tests\Feature\Projects;

use App\Models;
use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

/** Draft, active, on hold, completed, archived: every way there and back, and what is closed. */
class ProjectStatusTest extends ProjectTestCase
{
    private const ALLOWED = ['draft>active', 'active>on_hold', 'active>completed', 'on_hold>active', 'on_hold>completed', 'completed>active'];

    private const NEEDS_REASON = ['active>on_hold', 'completed>active'];

    public static function ways(): array
    {
        $ways = [];
        foreach (['draft', 'active', 'on_hold', 'completed', 'archived'] as $from) {
            foreach (['draft', 'active', 'on_hold', 'completed', 'archived'] as $to) {
                $ways["{$from} to {$to}"] = [$from, $to];
            }
        }

        return $ways;
    }

    #[DataProvider('ways')]
    public function test_every_change_of_status(string $from, string $to): void
    {
        $this->setStatus($from);
        $this->actAs($this->manager);
        $way = "{$from}>{$to}";

        if (in_array($way, self::NEEDS_REASON, true)) {
            $this->ask('POST', "{$this->path}/status", ['status' => $to])->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $answer = $this->ask('POST', "{$this->path}/status", ['status' => $to, 'reason' => 'Floods']);

        if (in_array($way, self::ALLOWED, true)) {
            $answer->assertOk()->assertJsonPath('data.status', $to);
            $this->assertDatabaseHas('activity_logs', ['action' => 'project_status_changed', 'reason' => 'Floods', 'subject_id' => $this->project->id]);
        } else {
            // Draft and archived are not reached this way at all.
            $this->assertSame(in_array($to, ['draft', 'archived'], true) ? 422 : 409, $answer->status());
            $this->assertSame($from, DB::table('projects')->where('id', $this->project->id)->value('status'));
        }
    }

    public function test_an_active_project_needs_everything_and_the_answer_lists_what_is_missing(): void
    {
        $this->actAs($this->manager);
        $id = $this->draft();
        $this->assertCount(3, $this->ask('GET', "/projects/{$id}")->json('data.missing'));
        $start = fn () => $this->ask('POST', "/projects/{$id}/status", ['status' => 'active']);
        $this->assertSame(['Set a start date.', 'Add at least one objective.', 'Describe the study area.'], $start()->assertUnprocessable()->json('errors.missing'));

        $this->ask('PUT', "/projects/{$id}", ['start_date' => '2026-01-01', 'version' => 1])->assertOk();
        $this->ask('POST', "/projects/{$id}/objectives", ['title' => 'Measure lead'])->assertCreated();
        $this->assertSame(['Describe the study area.'], $start()->json('errors.missing'));
        $this->ask('PUT', "/projects/{$id}/study-area", ['name' => 'Savar', 'country' => 'BD', 'version' => null])->assertOk();

        DB::table('project_user')->where('project_id', $id)->update(['member_role' => 'viewer']);
        $this->assertSame(['Name an active Project Manager.'], array_values(app(\App\Services\Projects\ProjectPlan::class)->missing(Project::query()->findOrFail($id))));
        DB::table('project_user')->where('project_id', $id)->update(['member_role' => 'manager']);
        $start()->assertOk()->assertJsonPath('data.missing', []);
    }

    public function test_an_active_project_keeps_what_it_needs(): void
    {
        $this->actAs($this->manager);
        $this->ask('PUT', $this->path, ['start_date' => null, 'version' => $this->version()])->assertUnprocessable();
        $this->ask('DELETE', "{$this->path}/objectives/{$this->objective->id}")->assertUnprocessable();
        $this->assertModelExists($this->objective);
        $this->setStatus('on_hold');
        $this->ask('DELETE', "{$this->path}/objectives/{$this->objective->id}")->assertOk();
    }

    #[DataProvider('archivable')]
    public function test_archive_hides_and_keeps_and_restore_returns_to_the_same_status(string $status, bool $allowed): void
    {
        $sample = $this->sample();
        $this->setStatus($status);
        $this->actAs($this->manager);
        if (! $allowed) {
            $this->ask('POST', "{$this->path}/archive", ['reason' => 'x'])->assertConflict();

            return;
        }
        $this->ask('POST', "{$this->path}/archive")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->ask('POST', "{$this->path}/archive", ['reason' => 'Funding ended'])->assertOk()->assertJsonPath('data.status', 'archived')->assertJsonPath('data.can.restore', true);
        $this->ask('GET', '/projects')->assertJsonCount(0, 'data');
        $this->ask('GET', '/projects?status=archived')->assertJsonCount(1, 'data');
        $this->ask('GET', '/research/summary')->assertJsonPath('data.projects', 0);
        $this->ask('GET', $this->path)->assertOk();
        $this->ask('POST', "{$this->path}/restore")->assertOk()->assertJsonPath('data.status', $status);
        $this->ask('POST', "{$this->path}/restore")->assertConflict();
        $this->assertModelExists($sample);
    }

    public static function archivable(): array
    {
        return ['draft' => ['draft', true], 'active' => ['active', false], 'on hold' => ['on_hold', true], 'completed' => ['completed', true], 'archived' => ['archived', false]];
    }

    #[DataProvider('closed')]
    public function test_a_closed_project_refuses_every_change(string $status): void
    {
        Storage::fake('local');
        $site = $this->site();
        $sample = $this->sample(['sampling_site_id' => $site->id, 'sample_type' => 'surface_water']);
        $this->results($sample, ['Pb' => 1.0], attributes: ['validation_status' => 'pending']);
        $result = Models\Measurement::query()->value('id');
        $note = Models\ResearchNote::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->manager->id])->id;
        $task = Models\ProjectTask::factory()->create(['project_id' => $this->project->id, 'assigned_to' => $this->manager->id])->id;
        $report = Models\Report::factory()->create(['project_id' => $this->project->id, 'status' => 'draft'])->id;
        $file = Models\Attachment::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->manager->id, 'attachable_type' => 'project', 'attachable_id' => $this->project->id])->id;
        Models\Role::findBySlug('project_manager')->permissions()->sync(Models\Permission::query()->pluck('id'));
        $this->setStatus($status);
        $tables = ['projects', 'project_user', 'project_objectives', 'project_study_areas', 'project_milestones', 'project_tasks', 'sampling_sites', 'samples', 'measurements', 'research_notes', 'reports', 'attachments', 'analyses', 'activity_logs'];
        $snapshot = fn () => array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->all(), $tables);
        $before = $snapshot();
        $id = $this->project->id;

        foreach ([$this->manager, $this->owner] as $who) {
            $this->actAs($who);
            foreach ([
                ['PUT', $this->path, ['name' => 'x', 'version' => $this->version()]],
                ['DELETE', $this->path, ['code' => $this->project->project_code]],
                ['POST', "{$this->path}/objectives", ['title' => 'x']],
                ['PUT', "{$this->path}/objectives/order", ['ids' => [$this->objective->id]]],
                ['PUT', "{$this->path}/objectives/{$this->objective->id}", ['title' => 'x', 'version' => 1]],
                ['PUT', "{$this->path}/objectives/{$this->objective->id}/status", ['status' => 'achieved']],
                ['DELETE', "{$this->path}/objectives/{$this->objective->id}", []],
                ['PUT', "{$this->path}/study-area", ['name' => 'x', 'country' => 'BD', 'version' => 1]],
                ['POST', "{$this->path}/milestones", ['title' => 'x', 'category' => 'planning', 'start_date' => '2026-02-01', 'due_date' => '2026-02-01']],
                ['POST', "{$this->path}/milestones/starter", []],
                ['PUT', "{$this->path}/milestones/{$this->milestone->id}", ['title' => 'x', 'version' => 1]],
                ['PUT', "{$this->path}/milestones/{$this->milestone->id}/status", ['status' => 'done']],
                ['DELETE', "{$this->path}/milestones/{$this->milestone->id}", []],
                ['POST', "{$this->path}/members", ['user_id' => $this->manager->id, 'member_role' => 'manager']],
                ['DELETE', "{$this->path}/members/{$this->viewer->id}", []],
                ['POST', '/sampling-sites', ['project_id' => $id, 'site_name' => 'x', 'site_type' => 'river', 'latitude' => 1, 'longitude' => 1, 'country' => 'BD', 'sampling_environment' => 'water']],
                ['PUT', "/sampling-sites/{$site->id}", ['site_name' => 'x']],
                ['DELETE', "/samples/{$sample->id}", []],
                ['PUT', "/samples/{$sample->id}", ['sample_description' => 'x']],
                ['POST', "/measurements/{$result}/review", ['decision' => 'approved']],
                ['PUT', "/research-notes/{$note}", ['title' => 'x']],
                ['POST', '/research-notes', ['project_id' => $id, 'title' => 'x', 'content' => 'x']],
                ['POST', "/tasks/{$task}/done", []],
                ['POST', "/reports/{$report}/submit", []],
                ['POST', '/reports', ['project_id' => $id, 'title' => 'x', 'report_type' => 'project_report']],
                ['POST', '/analyses', ['project_id' => $id, 'medium' => 'water', 'analysis_type' => 'correlation', 'name' => 'x']],
                ['DELETE', "/attachments/{$file}", []],
            ] as [$method, $path, $body]) {
                // Somebody else's private note is hidden from the Owner.
                $this->assertContains($this->ask($method, $path, $body)->status(), str_contains($path, 'notes/') ? [409, 404] : [409], "{$method} {$path}");
            }
            $this->post(self::API.'/attachments', ['type' => 'project', 'id' => $id, 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json'])->assertConflict();
            $import = UploadedFile::fake()->createWithContent('a.csv', "site_code,sample_code,sample_type,collection_date\n{$site->site_code},N-1,surface_water,2026-02-01\n");
            $this->post(self::API.'/samples/import', ['project_id' => $id, 'file' => $import], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json'])->assertConflict();
        }
        $this->assertEquals($before, $snapshot());
        $this->ask('GET', $this->path)->assertOk()->assertJsonPath('data.can.update', false);
        $this->ask('GET', '/samples')->assertJsonPath('data.0.can.update', false);
    }

    public static function closed(): array
    {
        return ['completed' => ['completed'], 'archived' => ['archived']];
    }

    public function test_only_an_empty_draft_is_deleted_and_only_with_its_code(): void
    {
        $this->actAs($this->manager);
        $id = $this->draft(['project_code' => 'EMPTY-1']);
        $this->ask('POST', "/projects/{$id}/objectives", ['title' => 'x'])->assertCreated();
        $this->ask('PUT', "/projects/{$id}/study-area", ['name' => 'x', 'country' => 'BD', 'version' => null])->assertOk();
        $this->ask('DELETE', "/projects/{$id}")->assertUnprocessable();
        $this->ask('DELETE', "/projects/{$id}", ['code' => 'empty-1'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->ask('DELETE', "/projects/{$id}", ['code' => 'EMPTY-1'])->assertOk();
        $this->ask('GET', "/projects/{$id}")->assertNotFound();
        $this->assertSame(0, DB::table('projects')->where('id', $id)->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'project_deleted', 'subject_id' => $id]);

        foreach (['active', 'on_hold'] as $status) {
            $this->setStatus($status);
            $this->ask('DELETE', $this->path, ['code' => $this->project->project_code])->assertConflict();
        }
    }

    public function test_a_draft_with_data_is_not_deleted(): void
    {
        $this->actAs($this->manager);
        foreach ([
            'sampling sites' => fn (int $id) => Models\SamplingSite::factory()->create(['project_id' => $id]),
            'samples' => fn (int $id) => Models\Sample::factory()->create(['sampling_site_id' => Models\SamplingSite::factory()->create(['project_id' => $id])->id]),
            'files' => fn (int $id) => Models\Attachment::factory()->create(['project_id' => $id, 'attachable_type' => 'project', 'attachable_id' => $id]),
            'research notes' => fn (int $id) => Models\ResearchNote::factory()->create(['project_id' => $id])->delete(), // archived ones count too
        ] as $name => $make) {
            $id = $this->draft(['project_code' => 'D-'.strlen($name).$name[0]]);
            $make($id);
            $this->assertStringContainsString($name, $this->ask('DELETE', "/projects/{$id}", ['code' => 'D-'.strlen($name).$name[0]])->assertConflict()->json('message'));
            $this->assertDatabaseHas('projects', ['id' => $id]);
        }
    }
}
