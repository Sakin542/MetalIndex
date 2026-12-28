<?php

namespace Tests\Feature\Sampling;

use App\Models\Organization;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Models\SamplingVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Who may do what with sampling plans, and what nobody outside a project gets to see. */
class PlanAccessTest extends SamplingTestCase
{
    /** @return array<string, array{string, string, array<string, mixed>, list<int>}> name => method, path, body, answers when it is allowed */
    private function calls(int $id, int $point = 1, int $visit = 1): array
    {
        $at = "/sampling-plans/{$id}";
        $version = SamplingPlan::query()->withoutGlobalScopes()->find($id)?->version ?? 1;
        $place = ['latitude' => 23.75, 'longitude' => 90.35, 'reason' => 'x'];

        return [
            ...array_combine(array_map(fn ($p) => "get {$p}", $views = ['', '/strata', '/exclusions', '/map', '/generate', '/points', '/visits', '/versions', '/history', '/export?format=csv']), array_map(fn ($p) => ['GET', $at.$p, [], [200]], $views)),
            'edit' => ['PUT', $at, ['version' => $version, 'objective' => 'x'], [200]], 'edit strata' => ['PUT', "{$at}/strata", ['version' => $version + 1, 'zones' => []], [200, 409]], 'edit exclusions' => ['PUT', "{$at}/exclusions", ['version' => 99, 'zones' => []], [409]],
            'edit check' => ['POST', "{$at}/check", [], [200]], 'edit cancel' => ['DELETE', "{$at}/generate", [], [409]], 'edit decide' => ['POST', "{$at}/points/decide", ['action' => 'accept'], [200]], 'edit suggest' => ['POST', "{$at}/points/suggest", [], [201]],
            'edit point' => ['PUT', "{$at}/points/{$point}", $place, [200]], 'edit add' => ['POST', "{$at}/points", $place, [201]], 'edit replace' => ['POST', "{$at}/points/{$point}/replace", $place, [201]], 'edit generate' => ['POST', "{$at}/generate", ['version' => 99], [409]],
            'edit version' => ['POST', "{$at}/versions", ['reason' => 'x'], [409]],
            'manage visit' => ['POST', "{$at}/visits", ['start_date' => '2026-02-01', 'end_date' => '2026-02-01'], [201]], 'manage move' => ['PUT', "{$at}/visits/{$visit}", ['start_date' => '2026-02-01', 'end_date' => '2026-02-01', 'version' => 99], [409]], 'manage report' => ['PUT', "{$at}/visits/{$visit}/status", ['status' => 'in_progress', 'version' => 1], [200]],
            'manage sites' => ['POST', "{$at}/create-sites", ['site_type' => 'river'], [409]], 'manage approve' => ['POST', "{$at}/approve", ['version' => 99], [409]], 'manage archive' => ['POST', "{$at}/archive", [], [200]], 'manage restore' => ['POST', "{$at}/restore", [], [200]],
        ];
    }

    /** A draft with points and a visit. @return array{int, int, int} */
    private function drafted(): array
    {
        $id = $this->plan()['id'];
        $this->generate($id)->assertOk();

        return [$id, $this->points($id)[0]['id'], $this->visits($id, ['start_date' => '2026-01-10', 'end_date' => '2026-01-10'])[0]['id']];
    }

    public function test_what_each_role_may_do(): void
    {
        foreach (['analyst' => ['get'], 'reviewer' => ['get'], 'researcher' => ['get', 'edit'], 'manager' => ['get', 'edit', 'manage']] as $role => $allowed) {
            [$id, $point, $visit] = $this->drafted();
            $this->actAs($this->{$role});
            $can = $this->ask('GET', "/sampling-plans/{$id}")->assertOk()->json('data.can');
            $this->assertSame([in_array('edit', $allowed, true), in_array('manage', $allowed, true), in_array('manage', $allowed, true)], [$can['update'], $can['approve'], $can['schedule']], $role);
            foreach ($this->calls($id, $point, $visit) as $name => [$method, $path, $body, $answers]) {
                $answer = $this->ask($method, $path, $body)->getStatusCode();
                $this->assertContains($answer, in_array(explode(' ', $name)[0], $allowed, true) ? $answers : [403], "{$role}: {$name}");
            }
            $create = in_array('edit', $allowed, true);
            $this->ask('POST', "{$this->path}/sampling-plans", ['name' => 'x', 'sample_environment' => 'soil', 'method' => 'manual'])->assertStatus($create ? 201 : 403);
            $this->ask('GET', "{$this->path}/sampling-plans")->assertOk()->assertJsonPath('meta.can_create', $create);
            $this->ask('GET', '/sampling-plans')->assertOk()->assertJsonPath('meta.can_create', $create);
            $this->ask('GET', '/sampling-plans/sample-size?deviation=1&margin=1&confidence=95')->assertOk();
            $this->ask('GET', '/sampling-visits')->assertOk();
        }
    }

    public function test_viewers_see_approved_plans_only(): void
    {
        [$draft, $point, $visit] = $this->drafted();
        $id = $this->approved(['name' => 'In force']);
        $this->visits($id, ['notes' => 'secret gate']);
        $this->actAs($this->viewer);
        $missing = $this->ask('GET', '/sampling-plans/999999')->assertNotFound()->json();
        foreach ($this->calls($draft, $point, $visit) as $name => [$method, $path, $body]) {
            $this->assertSame($missing, $this->ask($method, $path, $body)->assertNotFound()->json(), $name);
        }
        $this->ask('GET', '/sampling-plans')->assertJsonPath('data.*.id', [$id]);
        $this->ask('GET', '/sampling-visits')->assertJsonPath('meta.total', 1)->assertDontSee('secret gate');
        foreach ($this->calls($id, $this->points($id)[0]['id'], SamplingVisit::query()->where('sampling_plan_id', $id)->value('id')) as $name => [$method, $path, $body]) {
            $this->assertSame($method === 'GET' ? 200 : 403, $this->ask($method, $path, $body)->getStatusCode(), $name);
        }
        // A superseded version is not approved any more.
        $this->actAs($this->manager);
        $new = $this->ask('POST', "/sampling-plans/{$id}/versions", ['reason' => 'x'])->json('data.id');
        $this->actAs($this->viewer);
        $this->ask('GET', "/sampling-plans/{$id}/versions")->assertJsonPath('data.*.id', [$id]);
        $this->actAs($this->manager);
        $this->approve($new)->assertOk();
        $this->actAs($this->viewer);
        $this->ask('GET', "/sampling-plans/{$id}")->assertNotFound();
        $this->ask('GET', "/sampling-plans/{$new}")->assertOk();
    }

    public function test_a_researcher_reports_only_visits_they_are_assigned_to(): void
    {
        $id = $this->approved();
        [$mine, $theirs] = [$this->visits($id, ['members' => [$this->researcher->id]])[0]['id'], $this->visits($id, ['start_date' => '2026-07-01', 'end_date' => '2026-07-01'])[0]['id']];
        $this->actAs($this->researcher);
        $this->ask('GET', "/sampling-plans/{$id}/visits")->assertJsonPath('data.0.can', ['update' => false, 'report' => true])->assertJsonPath('data.1.can', ['update' => false, 'report' => false]);
        $this->ask('PUT', "/sampling-plans/{$id}/visits/{$mine}/status", ['status' => 'completed', 'version' => 1])->assertOk();
        $this->ask('PUT', "/sampling-plans/{$id}/visits/{$theirs}/status", ['status' => 'completed', 'version' => 1])->assertForbidden();
        $this->ask('PUT', "/sampling-plans/{$id}/visits/{$mine}", ['start_date' => '2026-06-12', 'end_date' => '2026-06-12', 'version' => 2])->assertForbidden();
    }

    public function test_nobody_outside_the_project_or_the_organization_finds_anything(): void
    {
        [$own] = $this->drafted();
        $other = Organization::factory()->create();
        $make = function (Organization $organization) {
            return $this->inOrganization($organization, function () {
                $plan = (new SamplingPlan)->fill(['name' => 'hidden', 'sample_environment' => 'soil', 'method' => 'manual', 'settings' => []]);
                $plan->project_id = Project::factory()->create()->id;
                $plan->created_by = User::factory()->create()->id;
                $plan->save();
                $point = $plan->points()->create(['label' => 'P001', 'latitude' => 1, 'longitude' => 1, 'original_latitude' => 1, 'original_longitude' => 1, 'origin' => 'manual', 'status' => 'accepted', 'reason' => 'hidden']);
                $visit = $plan->visits()->make(['every' => 'once', 'start_date' => '2026-06-10', 'end_date' => '2026-06-10']);
                $visit->created_by = $plan->created_by;
                $visit->save();

                return [$plan->id, $point->id, $visit->id, $plan->project_id];
            });
        };
        $tables = ['sampling_plans', 'sampling_plan_points', 'sampling_visits', 'sampling_plan_zones', 'sampling_plan_runs', 'sampling_sites', 'activity_logs'];
        $this->actAs($this->manager);
        $missing = $this->ask('GET', '/sampling-plans/999999')->assertNotFound()->json();
        foreach ([$make($this->org), $make($other)] as [$plan, $point, $visit, $project]) {
            $before = array_map(fn ($t) => DB::table($t)->get()->all(), $tables);
            foreach ($this->calls($plan, $point, $visit) as $name => [$method, $path, $body]) {
                $this->assertSame($missing, $this->ask($method, $path, $body)->assertNotFound()->json(), $name);
            }
            // Their points and visits through an own plan.
            foreach ([['PUT', "points/{$point}", ['is_background' => true]], ['POST', "points/{$point}/replace", ['latitude' => 1, 'longitude' => 1, 'reason' => 'x']], ['PUT', "visits/{$visit}", ['start_date' => '2026-06-10', 'end_date' => '2026-06-10', 'version' => 1]], ['PUT', "visits/{$visit}/status", ['status' => 'completed', 'version' => 1]]] as [$method, $path, $body]) {
                $this->ask($method, "/sampling-plans/{$own}/{$path}", $body)->assertNotFound();
            }
            $this->ask('POST', "/sampling-plans/{$own}/points/decide", ['action' => 'accept', 'points' => [$point]])->assertUnprocessable();
            foreach (['GET', 'POST'] as $method) {
                $this->ask($method, "/projects/{$project}/sampling-plans", ['name' => 'x', 'sample_environment' => 'soil', 'method' => 'manual'])->assertNotFound();
            }
            $this->ask('GET', "/sampling-plans?project_id={$project}")->assertJsonCount(0, 'data');
            $this->ask('GET', "/sampling-visits?project_id={$project}")->assertJsonCount(0, 'data');
            $this->assertEquals($before, array_map(fn ($t) => DB::table($t)->get()->all(), $tables));
        }
        $this->ask('GET', '/sampling-plans')->assertJsonPath('meta.total', 1)->assertDontSee('hidden');
        $this->ask('GET', '/sampling-visits')->assertJsonPath('meta.total', 1)->assertDontSee('hidden');
    }

    public function test_plans_of_a_stopped_project_can_only_be_read(): void
    {
        [$id, $point, $visit] = $this->drafted();
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            foreach ([$this->manager, $this->researcher, User::query()->find($this->owner->user_id)] as $person) {
                $this->actAs($person);
                foreach ($this->calls($id, $point, $visit) as $name => [$method, $path, $body]) {
                    $this->assertSame($method === 'GET' ? 200 : 409, $this->ask($method, $path, $body)->getStatusCode(), "{$status}: {$name}");
                }
                $this->ask('POST', "{$this->path}/sampling-plans", ['name' => 'x', 'sample_environment' => 'soil', 'method' => 'manual'])->assertConflict();
                $this->assertSame([false], array_values(array_unique($this->ask('GET', "/sampling-plans/{$id}")->json('data.can'))));
            }
        }
    }

    public function test_lists_need_no_more_queries_for_more_rows(): void
    {
        $count = function (string $url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->ask('GET', $url)->assertOk();

            return count(DB::getQueryLog());
        };
        [$id] = $this->drafted();
        $this->visits($id, ['every' => 'weekly', 'count' => 2, 'members' => [$this->researcher->id]]);
        $this->visits($this->plan()['id'], ['members' => [$this->researcher->id]]);
        $this->ask('POST', "/sampling-plans/{$id}/points/suggest")->assertCreated();
        $urls = ['/sampling-plans', '/sampling-visits', "/sampling-plans/{$id}/visits", "/sampling-plans/{$id}/points", "/sampling-plans/{$id}/map"];
        $before = array_map($count, $urls);
        $this->visits($id, ['every' => 'weekly', 'count' => 10, 'members' => [$this->researcher->id]]);
        $this->visits($this->drafted()[0], ['members' => [$this->researcher->id, $this->analyst->id]]);
        $this->ask('POST', "/sampling-plans/{$id}/points/suggest", ['count' => 5])->assertCreated();
        foreach (array_map($count, $urls) as $i => $after) {
            $this->assertSame($before[$i], $after, $urls[$i]);
        }
    }
}
