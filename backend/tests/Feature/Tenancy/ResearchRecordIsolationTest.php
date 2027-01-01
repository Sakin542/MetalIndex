<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Organizations\OrganizationTestCase;

/**
 * Gives every research table, also those without endpoints of their own, the usual
 * endpoints, built the way TENANCY.md describes, and proves that
 * nobody reaches another organization or a project they do not belong to.
 *
 * A new table: add one line to RECORDS.
 */
class ResearchRecordIsolationTest extends OrganizationTestCase
{
    protected bool $sendsOrganization = false;

    /** alias => [model, column with text to search and change] */
    private const RECORDS = [
        'project' => [Project::class, 'name'],
        'sampling_site' => [Models\SamplingSite::class, 'site_name'],
        'sample' => [Models\Sample::class, 'sample_code'],
        'sample_transfer' => [Models\SampleTransfer::class, 'from_location'],
        'measurement' => [Models\Measurement::class, 'remarks'],
        'qaqc_record' => [Models\QAQCRecord::class, 'parameter'],
        'dataset' => [Models\Dataset::class, 'name'],
        'dataset_version' => [Models\DatasetVersion::class, 'file_path'],
        'analysis' => [Models\Analysis::class, 'name'],
        'analysis_version' => [Models\AnalysisVersion::class, 'change_summary'],
        'index_result' => [Models\IndexResult::class, 'methodology_version'],
        'report' => [Models\Report::class, 'title'],
        'research_note' => [Models\ResearchNote::class, 'title'],
        'citation' => [Models\Citation::class, 'title'],
        'attachment' => [Models\Attachment::class, 'original_name'],
    ];

    private Organization $b;

    /** A Researcher, member of one project of organization A, and Owner of organization B. */
    private OrganizationMember $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->b = Organization::factory()->create();
        $this->me = $this->member(user: $this->user(UserRole::Researcher));
        // Everything a platform role can allow inside a project, so only the organization and the project decide here.
        Models\Role::findBySlug('researcher')->permissions()->sync(Models\Permission::query()->where('slug', '!=', 'projects.view_all')->pluck('id'));

        Route::middleware(['api', 'auth:sanctum', 'active', 'verified', 'tenant'])->prefix('api/v1/test')->group(function () {
            foreach (self::RECORDS as $alias => [$class, $text]) {
                Route::model("t_{$alias}", $class);
                Route::get($alias, fn (Request $r) => [
                    'ids' => $class::query()->visibleTo($r->user())->when($r->query('search'), fn ($q, $s) => $q->where($text, 'like', "%{$s}%"))->orderBy('id')->pluck('id'),
                    'count' => $class::query()->visibleTo($r->user())->count(),
                ]);
                Route::get("{$alias}/export", fn (Request $r) => response()->streamDownload(function () use ($class, $text, $r) {
                    echo $class::query()->visibleTo($r->user())->pluck($text)->implode("\n");
                }));
                Route::post("{$alias}/bulk-delete", fn (Request $r) => [
                    'deleted' => $class::query()->visibleTo($r->user())->whereKey($r->input('ids'))->get()
                        ->each(fn (Model $m) => Gate::authorize('delete', $m))->count(),
                ]);
                Route::get("{$alias}/{t_{$alias}}", fn (Request $r) => ['id' => $r->route("t_{$alias}")->getKey()])->middleware("can:view,t_{$alias}");
                Route::put("{$alias}/{t_{$alias}}", function (Request $r) use ($alias, $text) {
                    $r->route("t_{$alias}")->forceFill([$text => $r->input('text')])->save();
                })->middleware("can:update,t_{$alias}");
                Route::delete("{$alias}/{t_{$alias}}", fn (Request $r) => $r->route("t_{$alias}")->delete())->middleware("can:delete,t_{$alias}");
                Route::post("{$alias}/{t_{$alias}}/files", fn (Request $r) => ['id' => Models\Attachment::factory()->create([
                    'attachable_type' => $r->route("t_{$alias}")->getMorphClass(), 'attachable_id' => $r->route("t_{$alias}")->getKey(),
                ])->id])->middleware("can:update,t_{$alias}");
            }
            Route::get('projects/{project}/samples', fn (Request $r, Project $project) => $project->samples()->visibleTo($r->user())->pluck('id'));
            Route::post('sample', function (Request $r) {
                $sample = new Models\Sample([...$r->all(), 'sample_type' => 'soil', 'collection_date' => '2026-01-01', 'collected_by' => $r->user()->id]);
                Gate::authorize('create', $sample);
                $sample->save();

                return response()->json(['id' => $sample->id], 201);
            });
        });
    }

    public static function records(): array
    {
        return array_map(fn (string $alias) => [$alias], array_combine(array_keys(self::RECORDS), array_keys(self::RECORDS)));
    }

    /** One record in a new project, with everything it needs. */
    private function record(string $alias, Organization $organization, string $text): Model
    {
        [$class, $column] = self::RECORDS[$alias];

        return $this->inOrganization($organization, function () use ($alias, $class, $column, $text) {
            $links = match ($alias) {
                'qaqc_record' => ['sample_id' => Models\Sample::factory()->create()->id],
                'attachment' => ['project_id' => Project::factory()->create()->id],
                default => [],
            };

            return $class::factory()->create([$column => $text, ...$links]);
        });
    }

    private function joinProjectOf(Model $record): void
    {
        $this->inOrganization($record->organization_id, fn () => Project::query()->findOrFail($record->projectId())
            ->members()->attach($this->me->user_id, ['member_role' => 'manager']));
    }

    private function here(): array
    {
        return ['X-Organization-Id' => $this->org->id];
    }

    #[DataProvider('records')]
    public function test_a_record_of_another_organization_or_project_does_not_exist(string $alias): void
    {
        [$class, $text] = self::RECORDS[$alias];
        $mine = $this->record($alias, $this->org, 'mine');
        $hidden = $this->record($alias, $this->org, 'hidden');
        $foreign = $this->record($alias, $this->b, 'foreign');
        $this->joinProjectOf($mine);
        $this->joinProjectOf($foreign); // even a row in project_user does not help without a membership in B
        $url = self::API."/test/{$alias}";
        $missing = $this->actingMe()->getJson("{$url}/999999", $this->here())->assertNotFound()->json();

        // Lists, counts, search, export.
        $this->getJson($url, $this->here())->assertOk()->assertExactJson(['ids' => [$mine->id], 'count' => 1]);
        foreach (['hidden', 'foreign'] as $search) {
            $this->getJson("{$url}?search={$search}", $this->here())->assertJsonPath('ids', []);
        }
        $this->assertSame('mine', $this->get("{$url}/export", $this->here())->assertOk()->streamedContent());

        // Changing the ID in the address.
        $before = DB::table($foreign->getTable())->whereIn('id', [$hidden->id, $foreign->id])->get();
        foreach ([$hidden, $foreign] as $record) {
            foreach ([['GET', ''], ['PUT', ''], ['DELETE', ''], ['POST', '/files']] as [$method, $path]) {
                $answer = $this->json($method, "{$url}/{$record->id}{$path}", ['text' => 'hacked'], $this->here())->assertNotFound();
                $this->assertSame($missing, $answer->json(), 'The same answer as for a record that does not exist');
            }
        }
        // IDs in a list, together with an own one.
        $this->postJson("{$url}/bulk-delete", ['ids' => [$mine->id, $hidden->id, $foreign->id]], $this->here())->assertOk()->assertJsonPath('deleted', 1);
        $this->assertEquals($before, DB::table($foreign->getTable())->whereIn('id', [$hidden->id, $foreign->id])->get());
        // Naming organization B does not open it either.
        $this->getJson("{$url}/{$foreign->id}", ['X-Organization-Id' => $this->b->id])->assertNotFound()->assertJsonPath('code', 'organization_not_found');

        $this->getJson("{$url}/{$mine->id}", $this->here())->assertOk();
    }

    #[DataProvider('records')]
    public function test_owners_see_every_project_of_their_organization_and_none_of_another(string $alias): void
    {
        $ids = [$this->record($alias, $this->org, 'one')->id, $this->record($alias, $this->org, 'two')->id];
        $foreign = $this->record($alias, $this->b, 'foreign');
        $url = self::API."/test/{$alias}";

        foreach ([$this->owner, $this->member(OrganizationRole::Admin)] as $manager) {
            $this->actAs($manager);
            $this->getJson($url, $this->here())->assertExactJson(['ids' => $ids, 'count' => 2]);
            $this->getJson("{$url}/{$foreign->id}", $this->here())->assertNotFound();
        }

        // The same person with two roles: everything in A, one's own projects in B.
        $this->member(OrganizationRole::Member, $this->b, user: $this->owner->user);
        $this->actAs($this->owner);
        $this->getJson($url, ['X-Organization-Id' => $this->b->id])->assertExactJson(['ids' => [], 'count' => 0]);
    }

    public function test_view_all_works_inside_the_own_organizations_only_and_ends_with_the_membership(): void
    {
        Models\Role::findBySlug('viewer')->permissions()->attach(Models\Permission::query()->where('slug', 'projects.view_all')->value('id'));
        $own = Project::factory()->create();
        $foreign = Project::factory()->create(['organization_id' => $this->b->id]);
        $viewer = $this->member();
        $this->actAs($viewer);
        $url = self::API.'/test/project';

        $this->getJson($url, $this->here())->assertJsonPath('ids', [$own->id]);
        $this->getJson("{$url}/{$foreign->id}", $this->here())->assertNotFound();
        // Seeing is not changing.
        $this->putJson("{$url}/{$own->id}", ['text' => 'x'], $this->here())->assertForbidden();

        $viewer->forceFill(['status' => 'removed'])->save();
        $this->getJson($url, $this->here())->assertNotFound();
    }

    public function test_a_platform_admin_reads_only_on_a_visit(): void
    {
        $project = Project::factory()->create();
        $note = Models\ResearchNote::factory()->create(['project_id' => $project->id, 'is_private' => true]);
        $admin = $this->user(UserRole::Admin);
        $this->actAs($admin);
        $this->getJson(self::API.'/test/project', $this->here())->assertJsonPath('ids', [$project->id]);
        $this->putJson(self::API."/test/project/{$project->id}", ['text' => 'x'], $this->here())->assertOk();

        $this->visitingAdmin();
        $this->getJson(self::API.'/test/project', $this->here())->assertJsonPath('ids', [$project->id]);
        $this->getJson(self::API."/test/project/{$project->id}", $this->here())->assertOk();
        $this->getJson(self::API."/test/research_note/{$note->id}", $this->here())->assertNotFound();
        foreach ([['PUT', "project/{$project->id}"], ['DELETE', "project/{$project->id}"], ['POST', 'sample']] as [$method, $path]) {
            $this->json($method, self::API."/test/{$path}", ['text' => 'x'], $this->here())->assertForbidden()->assertJsonPath('code', 'support_read_only');
        }
    }

    public function test_what_people_may_do_in_a_project_follows_the_role_there_and_the_permission(): void
    {
        $project = Project::factory()->create();
        $site = Models\SamplingSite::factory()->create(['project_id' => $project->id]);
        // Researchers only change samples they took; analysts see what went to their laboratory, or has a result.
        $this->actingMe();
        $sample = Models\Sample::factory()->create(['sampling_site_id' => $site->id, 'collected_by' => $this->me->user_id, 'status' => 'received']);
        Models\Measurement::factory()->create(['sample_id' => $sample->id]);
        $body = fn (string $code) => ['project_id' => $project->id, 'sampling_site_id' => $site->id, 'sample_code' => $code];

        foreach (['viewer' => 403, 'reviewer' => 403, 'analyst' => 403, 'researcher' => 200, 'manager' => 200] as $role => $status) {
            $project->members()->syncWithoutDetaching([$this->me->user_id => ['member_role' => $role]]);
            $this->getJson(self::API."/test/sample/{$sample->id}", $this->here())->assertOk();
            $this->putJson(self::API."/test/sample/{$sample->id}", ['text' => $role], $this->here())->assertStatus($status);
            $this->postJson(self::API.'/test/sample', $body("N-{$role}"), $this->here())->assertStatus($status === 200 ? 201 : 403);
            $this->putJson(self::API."/test/project/{$project->id}", ['text' => $role], $this->here())->assertStatus($role === 'manager' ? 200 : 403);
        }

        // The role in the project is not enough without the permission of the platform role.
        $this->me->user->setRole(UserRole::Viewer);
        $this->getJson(self::API."/test/sample/{$sample->id}", $this->here())->assertOk();
        $this->putJson(self::API."/test/sample/{$sample->id}", ['text' => 'x'], $this->here())->assertForbidden()->assertJsonMissingPath('code');
        $qaqc = Models\QAQCRecord::factory()->create(['sample_id' => $sample->id]);
        $this->getJson(self::API."/test/qaqc_record/{$qaqc->id}", $this->here())->assertForbidden();
    }

    public function test_ids_of_another_organization_in_the_body_are_refused_and_its_own_id_is_ignored(): void
    {
        $foreignSite = Models\SamplingSite::factory()->create(['organization_id' => $this->b->id]);
        $site = Models\SamplingSite::factory()->create();
        $this->actAs($this->owner);
        $create = fn (array $body) => $this->postJson(self::API.'/test/sample', ['sample_code' => 'S-1', ...$body], $this->here());

        foreach ([[$foreignSite->project_id, $foreignSite->id], [$site->project_id, $foreignSite->id], [999999, 999999]] as [$project, $id]) {
            $create(['project_id' => $project, 'sampling_site_id' => $id])->assertUnprocessable();
        }
        $this->assertDatabaseEmpty('samples');

        // organization_id is not fillable: outside production Laravel reports it, so leave it out of forms.
        $id = $create(['project_id' => $site->project_id, 'sampling_site_id' => $site->id])->assertCreated()->json('id');
        $this->assertDatabaseHas('samples', ['id' => $id, 'organization_id' => $this->org->id]);
    }

    public function test_nested_addresses_check_the_parent_too(): void
    {
        $sample = Models\Sample::factory()->create();
        $foreign = Models\Sample::factory()->create(['organization_id' => $this->b->id]);
        $this->joinProjectOf($sample);
        $other = Models\Sample::factory()->create();
        $this->actingMe();

        $this->getJson(self::API."/test/projects/{$sample->project_id}/samples", $this->here())->assertExactJson([$sample->id]);
        foreach ([$foreign, $other] as $hidden) {
            $this->getJson(self::API."/test/projects/{$hidden->project_id}/samples", $this->here())->assertNotFound()->assertJsonPath('message', 'Project not found.');
        }
    }

    private function actingMe(): static
    {
        $this->actAs(User::query()->findOrFail($this->me->user_id));

        return $this;
    }
}
