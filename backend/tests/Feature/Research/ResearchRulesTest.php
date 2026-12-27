<?php

namespace Tests\Feature\Research;

use App\Models;
use App\Models\Measurement;
use App\Support\Research\ResearchModules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Rules that are easy to break later: who decides, what stays, what a visit can do. */
class ResearchRulesTest extends ResearchTestCase
{
    public function test_a_support_visit_reads_every_module_and_changes_nothing(): void
    {
        $this->results($this->sample(), ['Pb' => 0.02], attributes: ['validation_status' => 'pending']);
        $this->actAs($this->visitingAdmin());

        foreach (str_replace('sampling-sites', 'sites', ResearchModules::NAMES) as $module) {
            $this->ask('GET', "/{$module}")->assertOk();
        }
        $this->ask('GET', '/measurements')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can.approve', false)->assertJsonPath('data.0.can.update', false);
        $this->ask('GET', '/reviews')->assertOk()->assertJsonCount(1, 'data.measurements');
        $this->ask('POST', '/research-notes', ['project_id' => $this->project->id, 'title' => 'x', 'content' => 'x'])->assertForbidden()->assertJsonPath('code', 'support_read_only');
    }

    public function test_each_role_opens_the_lists_its_permissions_allow(): void
    {
        foreach (['manager', 'researcher', 'analyst'] as $role) {
            $this->actAs($this->{$role});
            foreach (str_replace('sampling-sites', 'sites', ResearchModules::NAMES) as $module) {
                $this->ask('GET', "/{$module}")->assertOk();
            }
        }
        $this->actAs($this->viewer);
        foreach (str_replace('sampling-sites', 'sites', ResearchModules::NAMES) as $module) {
            $this->assertSame(in_array($module, ['laboratories', 'instruments', 'analytical-methods', 'qaqc-records', 'research-notes'], true) ? 403 : 200, $this->ask('GET', "/{$module}")->status(), $module);
        }
        $this->ask('GET', '/reviews')->assertForbidden();
    }

    public function test_comparing_and_progress_and_unusual_results(): void
    {
        foreach ([1, 1.1, 0.9, 1, 1.05, 0.95, 9] as $value) {
            $this->results($this->sample(), ['Pb' => $value]);
        }
        $this->results($this->sample(), ['Pb' => 100.0], attributes: ['validation_status' => 'pending', 'measurement_status' => 'pending']);
        $this->actAs($this->viewer);
        $this->ask('GET', '/compare?medium=water&group_by=site')->assertOk()->assertJsonCount(7, 'data.groups');
        $this->ask('GET', '/anomalies')->assertForbidden();
        $this->ask('GET', "/projects/{$this->project->id}/progress")->assertForbidden();

        $this->actAs($this->manager);
        $this->ask('GET', "/projects/{$this->project->id}/progress")->assertOk()->assertJsonPath('data.samples', 8)->assertJsonPath('data.results.approved', 7)->assertJsonPath('data.results.pending', 1);
        $this->actAs($this->analyst);
        $values = array_column($this->ask('GET', '/anomalies')->assertOk()->json('data'), 'measured_value');
        sort($values);
        $this->assertEquals([9, 100], $values);
    }

    public function test_history_stays(): void
    {
        $this->results($this->sample(), ['Pb' => 0.02]);
        $this->actAs($this->owner);
        $result = Measurement::query()->value('id');
        $this->ask('PUT', "/measurements/{$result}", ['measured_value' => 1, 'reason' => 'x'])->assertConflict();
        $this->ask('DELETE', "/measurements/{$result}")->assertConflict();

        $run = $this->ask('POST', '/index-runs', ['project_id' => $this->project->id, 'medium' => 'water', 'standard_id' => Models\Standard::query()->where('issuing_authority', 'WHO')->value('id')])->assertCreated()->json('data.id');
        $this->ask('POST', "/analyses/{$run}/run")->assertOk();
        $this->assertSame(3, Models\IndexResult::query()->where('calculation_status', 'superseded')->count());
        $this->ask('GET', '/index-results')->assertJsonPath('meta.total', 3) // the newest run
            ->assertJsonPath('data.0.reference', Models\Standard::query()->where('issuing_authority', 'WHO')->value('name'))->assertJsonPath('data.0.metal', null)->assertJsonMissingPath('data.0.calculation_metadata');
        $this->ask('DELETE', "/analyses/{$run}")->assertOk();
        $this->ask('GET', '/analyses')->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('analyses', ['id' => $run, 'status' => 'archived']);
    }

    public function test_notes_and_files_belong_to_their_author(): void
    {
        Storage::fake('local');
        $note = Models\ResearchNote::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->researcher->id, 'is_private' => false]);
        $here = ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json'];
        $send = fn (string $name, string $text = 'x') => $this->post(self::API.'/attachments', ['type' => 'research_note', 'id' => $note->id, 'file' => UploadedFile::fake()->createWithContent($name, $text)], $here);
        $this->actAs($this->researcher);
        $file = $send('a.txt')->assertCreated()->json('data.id');
        $send('page.html', '<script>1</script>')->assertUnprocessable();
        $path = Models\Attachment::query()->find($file)->file_path;

        $other = $this->user(\App\Enums\UserRole::Researcher);
        $this->member(user: $other);
        $this->project->members()->attach($other->id, ['member_role' => 'researcher']);
        $this->actAs($other);
        $this->ask('GET', "/research-notes/{$note->id}")->assertOk()->assertJsonPath('data.can.update', false);
        $this->ask('PUT', "/research-notes/{$note->id}", ['title' => 'x'])->assertForbidden();
        $this->ask('DELETE', "/attachments/{$file}")->assertForbidden();
        Storage::disk('local')->assertExists($path);
        $this->actAs($this->researcher);
        $this->ask('DELETE', "/attachments/{$file}")->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_last_manager_cannot_give_up_and_tasks_of_former_members_are_free_again(): void
    {
        $this->actAs($this->manager);
        $path = "/projects/{$this->project->id}";
        $this->ask('POST', "{$path}/members", ['user_id' => $this->manager->id, 'member_role' => 'viewer'])->assertUnprocessable();
        $outsider = $this->user();
        $this->member(user: $outsider);
        $this->ask('GET', "{$path}/candidates")->assertOk()->assertJsonFragment(['id' => $outsider->id, 'name' => $outsider->name])->assertDontSee($outsider->email);
        $this->ask('POST', '/tasks', ['project_id' => $this->project->id, 'kind' => 'task', 'title' => 'x', 'assigned_to' => $outsider->id])->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
        $task = $this->ask('POST', '/tasks', ['project_id' => $this->project->id, 'kind' => 'task', 'title' => 'x', 'assigned_to' => $this->researcher->id])->assertCreated()->json('data.id');
        $this->ask('DELETE', "{$path}/members/{$this->researcher->id}")->assertOk();
        $this->assertNull(Models\ProjectTask::query()->find($task)->assigned_to);
    }

    public function test_notifications_are_read_one_by_one_or_all_and_only_ones_own(): void
    {
        foreach ([$this->researcher, $this->analyst] as $user) {
            foreach (range(1, 2) as $i) {
                app(\App\Services\Research\Notifier::class)->send($user, 'task_assigned', "T{$i}", 'x', '/dashboard/tasks');
            }
        }
        $this->actAs($this->researcher);
        $id = $this->ask('GET', '/notifications')->assertJsonPath('meta.unread', 2)->json('data.0.id');
        $this->ask('POST', '/notifications/read', ['id' => $id])->assertOk();
        $this->ask('GET', '/notifications')->assertJsonPath('meta.unread', 1);
        $this->ask('POST', '/notifications/read')->assertOk();
        $this->ask('GET', '/notifications')->assertJsonPath('meta.unread', 0);
        $this->assertSame(2, $this->analyst->notifications()->whereNull('read_at')->count());
    }

    /** A day is a day: the server works in the time zone of Dhaka, where midnight is still the day before in UTC. */
    public function test_days_do_not_move_with_the_time_zone_of_the_server(): void
    {
        $before = date_default_timezone_get();
        date_default_timezone_set('Asia/Dhaka');
        try {
            $this->actAs($this->manager);
            $task = $this->ask('POST', '/tasks', ['project_id' => $this->project->id, 'kind' => 'task', 'title' => 'x', 'due_date' => '2026-12-28'])->assertCreated()->assertJsonPath('data.due_date', '2026-12-28')->json('data.id');
            $this->ask('GET', "/tasks/{$task}")->assertJsonPath('data.due_date', '2026-12-28');
            $transfer = Models\SampleTransfer::factory()->create(['sample_id' => $this->sample()->id, 'transfer_date' => '2026-03-01']);
            $this->ask('GET', "/sample-transfers/{$transfer->id}")->assertJsonPath('data.transfer_date', '2026-03-01');
        } finally {
            date_default_timezone_set($before);
        }
    }
}
