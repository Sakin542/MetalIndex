<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\ApiException;
use App\Exceptions\TenancyException;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Models\Attachment;
use App\Models\Dataset;
use App\Models\IndexResult;
use App\Models\Laboratory;
use App\Models\Measurement;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\Standard;
use App\Models\User;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The shared trait and global scope: the last line of defence when a query forgets the organization. */
class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->a, $this->b] = Organization::factory()->count(2)->create()->all();
    }

    public function test_queries_without_an_organization_fail_instead_of_returning_everything(): void
    {
        $project = Project::factory()->create(['organization_id' => $this->a->id]);

        foreach ([
            fn () => Project::query()->get(),
            fn () => Project::query()->count(),
            fn () => Project::query()->find($project->id),
            fn () => Project::query()->withTrashed()->exists(),
            fn () => Project::query()->update(['name' => 'x']),
            fn () => Project::query()->delete(),
            fn () => $this->a->projects()->get(),
            fn () => Organization::query()->withCount('projects')->get(),
            fn () => Project::query()->create(['name' => 'x']),
        ] as $i => $query) {
            try {
                $query();
                $this->fail("Query {$i} ran without an organization.");
            } catch (TenancyException) {
                $this->assertNull(TenantContext::current()->id());
            }
        }
        $this->assertSame(1, DB::table('projects')->whereNull('deleted_at')->count());
    }

    public function test_only_records_of_the_current_organization_are_found_counted_and_changed(): void
    {
        $own = Project::factory()->create(['organization_id' => $this->a->id, 'name' => 'Own']);
        $foreign = Project::factory()->create(['organization_id' => $this->b->id, 'name' => 'Foreign']);

        $this->useOrganization($this->a);

        $this->assertSame([$own->id], Project::query()->pluck('id')->all());
        $this->assertSame(1, Project::query()->count());
        $this->assertNull(Project::query()->find($foreign->id));
        $this->assertFalse(Project::query()->where('name', 'like', 'For%')->orWhere('id', $foreign->id)->exists(), 'orWhere cannot escape');
        $this->assertSame(0, Project::query()->whereKey($foreign->id)->update(['name' => 'Hacked']));
        $this->assertSame(0, Project::query()->whereKey($foreign->id)->delete());
        $this->assertSame(0, $this->b->projects()->count(), 'A relation of another organization is empty');
        $this->assertDatabaseHas('projects', ['id' => $foreign->id, 'name' => 'Foreign', 'deleted_at' => null]);
    }

    public function test_the_organization_is_set_on_create_and_never_changes(): void
    {
        $this->useOrganization($this->a);
        $project = Project::factory()->create();
        $this->assertSame($this->a->id, $project->organization_id);

        try {
            $project->forceFill(['organization_id' => $this->b->id])->save();
            $this->fail('The organization was changed.');
        } catch (TenancyException) {
            $this->assertDatabaseHas('projects', ['id' => $project->id, 'organization_id' => $this->a->id]);
        }

        $this->expectException(TenancyException::class);
        (new Laboratory)->forceFill(['organization_id' => $this->b->id, 'name' => 'x', 'laboratory_code' => 'x', 'country' => 'BD'])->save();
    }

    public function test_a_record_loaded_in_one_organization_cannot_be_saved_or_deleted_in_another(): void
    {
        $project = Project::factory()->create(['organization_id' => $this->a->id]);
        $this->useOrganization($this->b);

        foreach ([fn () => $project->fill(['name' => 'x'])->save(), fn () => $project->delete(), fn () => $project->forceDelete()] as $change) {
            try {
                $change();
                $this->fail('Changed a record of another organization.');
            } catch (ModelNotFoundException) {
                $this->assertDatabaseMissing('projects', ['id' => $project->id, 'name' => 'x']);
            }
        }
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'deleted_at' => null]);
    }

    public function test_a_parent_of_another_organization_is_refused_like_one_that_does_not_exist(): void
    {
        $foreignProject = Project::factory()->create(['organization_id' => $this->b->id]);
        $foreignLab = Laboratory::factory()->create(['organization_id' => $this->b->id]);
        $this->useOrganization($this->a);
        $measurement = Measurement::factory()->create();
        $messages = [];

        foreach ([$foreignProject->id, 999999] as $id) {
            try {
                SamplingSite::factory()->create(['project_id' => $id]);
                $this->fail('Accepted a foreign project.');
            } catch (ValidationException $e) {
                $messages[] = $e->errors();
            }
        }
        $this->assertSame($messages[0], $messages[1]);

        $this->expectException(ValidationException::class);
        $measurement->update(['laboratory_id' => $foreignLab->id]); // also on update
    }

    public function test_records_of_two_projects_cannot_be_mixed(): void
    {
        $this->useOrganization($this->a);
        [$one, $two] = Project::factory()->count(2)->create();
        $analysis = Analysis::factory()->create(['project_id' => $one->id]);
        $sample = Sample::factory()->create(['sampling_site_id' => SamplingSite::factory()->create(['project_id' => $two->id])->id]);
        $dataset = Dataset::factory()->create(['project_id' => $two->id]);

        foreach ([
            fn () => IndexResult::factory()->create(['analysis_id' => $analysis->id, 'sample_id' => $sample->id]),
            fn () => $analysis->update(['dataset_id' => $dataset->id]),
            fn () => Attachment::factory()->create(['project_id' => $one->id, 'attachable_type' => 'sample', 'attachable_id' => $sample->id]),
        ] as $i => $link) {
            try {
                $link();
                $this->fail("Link {$i} crossed projects.");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_attachment_cannot_point_at_a_record_of_another_organization(): void
    {
        $foreign = Sample::factory()->create(['organization_id' => $this->b->id]);
        $this->useOrganization($this->a);

        $this->expectException(ValidationException::class);
        Attachment::factory()->create(['attachable_type' => 'sample', 'attachable_id' => $foreign->id]);
    }

    public function test_the_database_itself_refuses_links_across_organizations(): void
    {
        $site = SamplingSite::factory()->create(['organization_id' => $this->a->id]);

        $this->expectException(QueryException::class);
        DB::table('sampling_sites')->where('id', $site->id)->update(['organization_id' => $this->b->id]);
    }

    public function test_codes_are_unique_inside_an_organization_only(): void
    {
        SamplingSite::factory()->create(['organization_id' => $this->a->id, 'site_code' => 'RIV-01']);
        SamplingSite::factory()->create(['organization_id' => $this->b->id, 'site_code' => 'RIV-01']);

        $this->expectException(QueryException::class);
        SamplingSite::factory()->create(['organization_id' => $this->a->id, 'site_code' => 'RIV-01']); // another project
    }

    public function test_shared_records_are_visible_to_all_and_own_ones_to_their_organization(): void
    {
        $shared = Standard::factory()->create(['name' => 'WHO', 'version' => '1']);
        $this->inOrganization($this->a, fn () => Standard::factory()->create(['name' => 'WHO', 'version' => '1', 'issuing_authority' => $shared->issuing_authority]));
        $this->inOrganization($this->b, fn () => Standard::factory()->create(['name' => 'B only']));

        $this->assertSame(['WHO'], Standard::query()->pluck('name')->all(), 'Without an organization only shared records');
        $this->useOrganization($this->a);
        $this->assertSame(2, Standard::query()->count());
        $this->assertFalse(Standard::query()->where('name', 'B only')->exists());
    }

    public function test_shared_records_are_read_only_for_organizations(): void
    {
        $shared = Standard::factory()->create(['description' => 'Original']);
        $this->useOrganization($this->a);
        $own = Standard::factory()->create();

        foreach ([fn () => Standard::query()->find($shared->id)->update(['description' => 'x']), fn () => Standard::query()->find($shared->id)->delete()] as $change) {
            try {
                $change();
                $this->fail('A shared record was changed.');
            } catch (ApiException $e) {
                $this->assertSame(403, $e->status());
            }
        }
        Standard::query()->update(['description' => 'Mine']); // bulk: own ones only
        $this->assertSame(['Original', 'Mine'], [$shared->fresh()->description, $own->fresh()->description]);
        $this->assertSame(1, Standard::query()->delete());
        $this->assertModelExists($shared);
    }

    public function test_platform_entries_and_entries_of_an_organization_never_appear_together(): void
    {
        ActivityLog::factory()->create(['description' => 'platform']);
        foreach (['a' => $this->a, 'b' => $this->b] as $name => $organization) {
            $this->inOrganization($organization, fn () => ActivityLog::factory()->create(['description' => $name]));
        }

        $this->assertSame(['platform'], ActivityLog::query()->pluck('description')->all());
        $this->useOrganization($this->a);
        $this->assertSame(['a'], ActivityLog::query()->pluck('description')->all());
    }

    public function test_notifications_show_personal_ones_and_those_of_the_current_organization(): void
    {
        $user = User::factory()->create();
        $notify = fn (string $title) => $user->notifications()->create(['id' => (string) str()->uuid(), 'type' => 't', 'data' => ['title' => $title]]);
        $notify('personal');
        $this->inOrganization($this->a, fn () => $notify('a'));
        $this->inOrganization($this->b, fn () => $notify('b'));

        $titles = fn () => $user->notifications()->get()->pluck('title')->sort()->values()->all();
        $this->assertSame(['personal'], $titles());
        $this->assertSame(['a', 'personal'], $this->inOrganization($this->a, $titles));
        $this->inOrganization($this->a, fn () => $user->notifications()->get()->each->markAsRead());
        $this->assertSame(1, DB::table('notifications')->whereNull('read_at')->count(), 'Only the one of organization B is unread');
        $this->assertInstanceOf(Notification::class, $user->notifications()->first());
    }

    public function test_the_context_is_restored_even_after_an_error(): void
    {
        $context = TenantContext::current();
        $this->useOrganization($this->a);

        try {
            $context->run($this->b, function () use ($context) {
                $this->assertSame($this->b->id, $context->id());
                throw new \RuntimeException('x');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($this->a->id, $context->id());
        $this->assertNull($context->platform(fn () => $context->id()));
        $this->assertSame($this->a->id, $context->id());
    }

    public function test_reading_across_organizations_never_allows_writing(): void
    {
        $project = Project::factory()->create(['organization_id' => $this->a->id]);
        $read = new \ReflectionMethod(AcrossOrganizations::class, 'read');

        $this->expectException(TenancyException::class);
        $read->invoke(null, fn () => $project->update(['name' => 'x']));
    }
}
