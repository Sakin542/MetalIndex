<?php

namespace Tests\Feature\Spatial;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\SpatialAnalysis;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Who may do what with a spatial analysis. */
class SpatialAccessTest extends SpatialTestCase
{
    private SpatialAnalysis $analysis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wells(5);
        $this->analysis = $this->analysis(as: $this->researcher);
    }

    private function code(User $as, string $method, string $path = '', array $data = []): int
    {
        return $this->actingAs($as)->ask($method, "/spatial-analyses/{$this->analysis->id}{$path}", $data)->status();
    }

    public function test_the_table_of_roles(): void
    {
        // [manager, researcher who made it, another researcher, analyst, viewer]
        $other = $this->user(UserRole::Researcher);
        $this->member(user: $other);
        $this->project->members()->attach($other->id, ['member_role' => 'researcher']);
        $people = [$this->manager, $this->researcher, $other, $this->analyst, $this->viewer];
        $new = ['name' => 'New', 'kind' => 'heatmap', 'filters' => self::filters(), 'settings' => []];

        $create = array_map(fn (User $u) => $this->actingAs($u)->ask('POST', "{$this->path}/spatial-analyses", $new)->status(), $people);
        $this->assertSame([200, 200, 200, 403, 403], $create);
        $this->assertSame([200, 200, 200, 200, 404], array_map(fn (User $u) => $this->code($u, 'GET', '/result'), $people));
        $this->assertSame([200, 200, 403, 403, 404], array_map(fn (User $u) => $this->code($u, 'POST', '/run'), $people));
        $this->assertSame([201, 201, 201, 403, 404], array_map(fn (User $u) => $this->code($u, 'POST', '/snapshot', ['name' => 'Copy']), $people));
        $this->assertSame([200, 403, 403, 403, 403], array_map(fn (User $u) => $this->code($u, 'POST', '/share', ['shared' => true]), $people));
        // Shared now: viewers look, and nothing more.
        $this->assertSame([200, 200, 403, 403, 403], [$this->code($this->viewer, 'GET'), $this->code($this->viewer, 'GET', '/result'), $this->code($this->viewer, 'POST', '/run'), $this->code($this->viewer, 'PUT', '', ['version' => 1, 'name' => 'X']), $this->code($this->viewer, 'POST', '/snapshot', ['name' => 'X'])]);
        $this->assertSame([200, 403, 403, 403, 404], array_map(fn (User $u) => $this->code($u, 'POST', '/archive'), $people));
        $this->assertSame([200, 200, 200, 200, 404], array_map(fn (User $u) => $this->code($u, 'GET'), $people));
        $this->assertSame(200, $this->code($this->manager, 'POST', '/restore'));
    }

    public function test_viewers_never_see_results_that_nobody_approved(): void
    {
        $this->measured($this->wells[0], 77, ['collection_date' => '2026-02-01'], ['validation_status' => 'pending']);
        $filters = self::filters(['status' => 'preliminary']);
        $this->actingAs($this->viewer)->ask('POST', "{$this->path}/spatial-analyses/check", ['kind' => 'distribution', 'filters' => $filters])->assertForbidden();
        $this->assertSame(200, $this->code($this->manager, 'PUT', '', ['version' => 1, 'filters' => $filters]));
        $this->assertSame(422, $this->code($this->manager, 'POST', '/share', ['shared' => true]));
        $this->assertStringContainsString('PRELIMINARY', $this->ask('GET', "/spatial-analyses/{$this->analysis->id}/export?format=csv")->streamedContent());

        // Approved results only again, and shared: the preliminary version stays hidden.
        $this->assertSame(200, $this->code($this->manager, 'PUT', '', ['version' => 2, 'filters' => self::filters()]));
        $this->assertSame(200, $this->code($this->manager, 'POST', '/share', ['shared' => true]));
        $this->assertSame([200, 404, 200], [$this->code($this->viewer, 'GET', '/result'), $this->code($this->viewer, 'GET', '/result?version=2'), $this->code($this->viewer, 'GET', '/result?version=1')]);
        $this->assertSame([3, 1], array_column($this->ask('GET', "/spatial-analyses/{$this->analysis->id}/versions")->json('data'), 'number'));
        $this->assertSame(404, $this->code($this->viewer, 'GET', '/versions/3/compare'));
        $this->assertSame(0, $this->ask('GET', "{$this->path}/spatial-options")->json('data.metals.0.pending'));
        // Preliminary again: no longer shared.
        $this->assertSame(200, $this->code($this->manager, 'PUT', '', ['version' => 3, 'filters' => $filters]));
        $this->assertSame(404, $this->code($this->viewer, 'GET'));
    }

    public function test_people_outside_the_project_and_the_organization_find_nothing(): void
    {
        $stranger = $this->newcomer();
        foreach ([['GET', ''], ['GET', '/status'], ['GET', '/result'], ['GET', '/versions'], ['GET', '/versions/1/compare'], ['GET', '/history'], ['GET', '/export?format=csv'], ['POST', '/export'], ['POST', '/run'], ['POST', '/cancel'], ['POST', '/share'], ['POST', '/archive'], ['POST', '/restore'], ['POST', '/snapshot'], ['PUT', '']] as [$method, $path]) {
            $this->assertSame(404, $this->code($stranger, $method, $path), "{$method} {$path}");
        }
        $this->assertSame(0, $this->ask('GET', '/spatial-analyses')->json('meta.total'));
        $this->ask('GET', "{$this->path}/spatial-analyses")->assertNotFound();
        $this->ask('GET', "{$this->path}/spatial-options")->assertNotFound();
        $this->ask('POST', "{$this->path}/spatial-analyses", [])->assertNotFound();
        $this->ask('POST', "{$this->path}/spatial-analyses/check", [])->assertNotFound();

        $elsewhere = Organization::factory()->create();
        $this->member(OrganizationRole::Owner, $elsewhere, user: $owner = $this->user());
        $this->actingAs($owner)->ask('GET', "/spatial-analyses/{$this->analysis->id}", organization: $elsewhere->id)->assertNotFound();
        $this->ask('GET', '/spatial-analyses', organization: $elsewhere->id)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_a_closed_project_is_read_only(): void
    {
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            $this->assertSame([200, 409, 409, 409], [$this->code($this->manager, 'GET', '/result'), $this->code($this->manager, 'POST', '/run'), $this->code($this->manager, 'POST', '/archive'), $this->code($this->manager, 'POST', '/snapshot', ['name' => 'X'])], $status);
            $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => 'New', 'kind' => 'heatmap', 'filters' => self::filters(), 'settings' => []])->assertConflict();
        }
    }

    public function test_the_list_has_no_query_for_each_row(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->manager)->ask('GET', "{$this->path}/spatial-analyses")->assertOk();

            return count(DB::getQueryLog());
        };
        $count(); // the first request also reads the roles
        $few = $count();
        foreach (range(1, 4) as $i) {
            $this->analysis('heatmap');
        }
        $this->assertSame($few, $count());
    }
}
