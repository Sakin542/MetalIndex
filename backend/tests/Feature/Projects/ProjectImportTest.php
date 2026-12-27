<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

/** Projects saved in the browser by an earlier version. */
class ProjectImportTest extends ProjectTestCase
{
    private const GOOD = ['id' => 'p-1', 'name' => 'Old survey', 'location' => 'Savar', 'status' => 'In Progress', 'startDate' => '2024-03-01', 'description' => 'From the browser'];

    private function import(array $projects, bool $preview = false): array
    {
        return $this->ask('POST', '/projects/import', ['projects' => $projects, 'preview' => $preview])->assertOk()->json('data');
    }

    public function test_the_preview_changes_nothing_and_the_import_makes_drafts(): void
    {
        $this->actAs($this->manager);
        $before = DB::table('projects')->count();
        $this->assertSame('ready', $this->import([self::GOOD], preview: true)[0]['result']);
        $this->assertSame($before, DB::table('projects')->count());

        $row = $this->import([self::GOOD])[0];
        $this->assertSame('imported', $row['result']);
        $this->ask('GET', "/projects/{$row['project']['id']}")->assertJsonPath('data.status', 'draft')->assertJsonPath('data.start_date', '2024-03-01')->assertJsonPath('data.study_area.name', 'Savar')
            ->assertJsonPath('data.my_role', 'manager');
        $this->assertDatabaseHas('activity_logs', ['action' => 'project_imported', 'subject_id' => $row['project']['id']]);
    }

    public function test_running_it_twice_imports_once(): void
    {
        $this->actAs($this->manager);
        $first = $this->import([self::GOOD])[0]['project']['id'];
        $again = $this->import([self::GOOD, [...self::GOOD, 'id' => 'p-2']]);
        $this->assertSame(['exists', 'imported'], array_column($again, 'result'));
        $this->assertSame($first, $again[0]['project']['id']);
        $this->assertSame(2, Project::query()->whereNotNull('import_key')->count());
    }

    public function test_broken_records_are_reported_and_do_not_stop_the_others(): void
    {
        $this->actAs($this->manager);
        $rows = $this->import(['damaged', ['id' => 'a'], [...self::GOOD, 'id' => 'b', 'startDate' => '2024-02-31'], [...self::GOOD, 'id' => 'c', 'name' => ['x']], self::GOOD, self::GOOD, null, [...self::GOOD, 'id' => 'd', 'location' => null, 'startDate' => '']]);
        $this->assertSame(['invalid', 'invalid', 'invalid', 'invalid', 'imported', 'invalid', 'invalid', 'imported'], array_column($rows, 'result'));
        $this->assertSame(['The project has no name.'], $rows[1]['errors']);
        $this->assertSame(['The start date is not a valid date.'], $rows[2]['errors']);
        $this->assertSame(2, Project::query()->whereNotNull('import_key')->count());
        $this->ask('POST', '/projects/import', ['projects' => array_fill(0, 101, self::GOOD)])->assertUnprocessable();
        $this->ask('POST', '/projects/import', ['projects' => 'x'])->assertUnprocessable();
    }
}
