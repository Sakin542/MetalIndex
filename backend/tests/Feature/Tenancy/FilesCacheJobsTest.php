<?php

namespace Tests\Feature\Tenancy;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Exceptions\TenancyException;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ResearchNote;
use App\Models\User;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use App\Support\Tenancy\TenantRule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\Organizations\OrganizationTestCase;

class FilesCacheJobsTest extends OrganizationTestCase
{
    private Organization $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = Organization::factory()->create();
        Storage::fake('local');
        CountProjects::$seen = [];
    }

    // Files -------------------------------------------------------------------------

    private function attachment(array $attributes = []): Attachment
    {
        $path = TenantFiles::store(UploadedFile::fake()->createWithContent('results.csv', 'Pb;0.01'), 'attachments');

        return Attachment::factory()->create(['file_path' => $path, 'original_name' => 'results / 1.csv', ...$attributes]);
    }

    public function test_every_organization_has_its_own_folder_and_cannot_reach_another_one(): void
    {
        $path = TenantFiles::store(UploadedFile::fake()->createWithContent('a.csv', str_repeat('x', 1024)), 'attachments');
        $this->assertStringStartsWith("organizations/{$this->org->id}/attachments/", $path);

        foreach ([$path, "organizations/{$this->org->id}/../{$this->org->id}/attachments/a.pdf", '../.env', null] as $foreign) {
            $this->inOrganization($this->other, function () use ($foreign) {
                TenantFiles::delete($foreign);
                $this->assertThrows(fn () => TenantFiles::download((string) $foreign, 'x.pdf'), \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
            });
        }
        Storage::disk('local')->assertExists($path);
        $this->assertSame([0, 1024], [$this->inOrganization($this->other, fn () => TenantFiles::usedBytes()), TenantFiles::usedBytes()]);
        TenantFiles::delete($path);
        $this->assertSame(0, TenantFiles::usedBytes());

        $this->useOrganization(null);
        $this->expectException(TenancyException::class);
        TenantFiles::store(UploadedFile::fake()->create('a.pdf', 1), 'attachments');
    }

    public function test_a_file_link_is_short_lived_and_checks_access_again_when_it_is_opened(): void
    {
        $project = Project::factory()->create();
        $member = $this->member();
        $project->members()->attach($member->user_id, ['member_role' => 'viewer']);
        $attachment = $this->attachment(['project_id' => $project->id]);
        $this->actAs($member);
        $here = ['X-Organization-Id' => $this->org->id];
        $link = fn () => self::API.$this->getJson(self::API."/attachments/{$attachment->id}/link", $here)->assertOk()->json('data.url');

        $url = $link();
        $response = $this->get($url)->assertOk();
        $this->assertSame('Pb;0.01', $response->streamedContent());
        $this->assertStringStartsWith('attachment;', $response->headers->get('content-disposition'));

        // Changing anything in the address breaks the signature.
        $this->getJson(str_replace("/{$this->org->id}/", "/{$this->other->id}/", $url))->assertForbidden();
        $this->getJson(strtok($url, '?'))->assertForbidden();

        $project->members()->detach($member->user_id);
        $this->getJson($url)->assertNotFound();
        $project->members()->attach($member->user_id, ['member_role' => 'viewer']);

        $member->forceFill(['status' => MembershipStatus::Suspended])->save();
        $this->getJson($url)->assertNotFound();
        $member->forceFill(['status' => MembershipStatus::Active])->save();

        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();
        $this->getJson($url)->assertNotFound();
        $this->org->forceFill(['status' => OrganizationStatus::Active])->save();

        $this->get($url)->assertOk();
        $this->travel(6)->minutes();
        $this->getJson($url)->assertForbidden();
    }

    public function test_no_link_is_made_for_files_of_others(): void
    {
        $foreign = $this->inOrganization($this->other, fn () => $this->attachment(['project_id' => Project::factory()->create()->id]));
        $hidden = $this->attachment(['project_id' => Project::factory()->create()->id]);
        $project = Project::factory()->create();
        $member = $this->member();
        $project->members()->attach($member->user_id, ['member_role' => 'manager']);
        $note = ResearchNote::factory()->create(['project_id' => $project->id, 'is_private' => true]);
        $private = $this->attachment(['attachable_type' => 'research_note', 'attachable_id' => $note->id]);
        $this->assertSame($project->id, $private->project_id, 'A file follows the project of its record');

        foreach ([$member, $this->owner] as $person) {
            $this->actAs($person);
            foreach ([$foreign, $private, ...($person === $member ? [$hidden] : [])] as $attachment) {
                $this->getJson(self::API."/attachments/{$attachment->id}/link", ['X-Organization-Id' => $this->org->id])
                    ->assertNotFound()->assertJsonPath('message', 'Attachment not found.');
            }
        }
    }

    // Cache -------------------------------------------------------------------------

    public function test_cached_values_of_organizations_and_users_never_mix(): void
    {
        $user = $this->owner->user;
        TenantCache::remember('total', 60, fn () => 'a');
        TenantCache::rememberFor($user, 'total', 60, fn () => 'mine');

        $this->assertSame('a', TenantCache::remember('total', 60, fn () => 'new'));
        $this->assertSame('b', $this->inOrganization($this->other, fn () => TenantCache::remember('total', 60, fn () => 'b')));
        $this->assertSame('other', TenantCache::rememberFor(User::factory()->create(), 'total', 60, fn () => 'other'));
        TenantCache::forget('total');
        $this->assertSame('fresh', TenantCache::remember('total', 60, fn () => 'fresh'));
        $this->assertSame('mine', TenantCache::rememberFor($user, 'total', 60, fn () => 'x'));

        $this->useOrganization(null);
        $this->expectException(TenancyException::class);
        TenantCache::remember('total', 60, fn () => 'x');
    }

    public function test_settings_are_cached_per_organization_and_new_after_a_change(): void
    {
        $this->member(OrganizationRole::Owner, $this->other, user: $this->owner->user);
        $this->actAs($this->owner);
        $language = fn (Organization $o) => $this->getJson($this->url('', $o))->assertOk()->json('data.organization.preferences.language');

        $this->assertSame(['en', 'en'], [$language($this->org), $language($this->other)]);
        $this->putJson($this->url('/settings'), ['language' => 'bn'])->assertOk();
        $this->assertSame(['bn', 'en'], [$language($this->org), $language($this->other)]);

        DB::table('organization_settings')->update(['value' => '"en"']);
        $this->assertSame('bn', $language($this->org), 'Read from the cache');
        $this->assertNotNull(Cache::get("org:{$this->org->id}:settings"));
    }

    // Jobs --------------------------------------------------------------------------

    public function test_a_queued_job_runs_in_the_organization_that_queued_it(): void
    {
        config(['queue.default' => 'database']);
        $own = Project::factory()->create(['name' => 'Own']);
        $foreign = Project::factory()->create(['organization_id' => $this->other->id, 'name' => 'Foreign']);

        CountProjects::dispatch($own);
        $this->inOrganization($this->other, fn () => CountProjects::dispatch($foreign, fail: true));
        TenantContext::current()->platform(fn () => CountProjects::dispatch());
        CountProjects::dispatch();
        $this->useOrganization(null);

        // The worker runs inside this process; after many tests that holds more than the 128 MB at which a worker stops.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096]);

        $this->assertSame([
            [$this->org->id, ['Own'], 'Own'],
            [$this->other->id, ['Foreign'], 'Foreign'],
            ['failed', $this->other->id],
            [null, TenancyException::class, null],
            ['failed', null],
            [$this->org->id, ['Own'], null],
        ], CountProjects::$seen);
        $this->assertNull(TenantContext::current()->id());
    }

    public function test_a_job_that_runs_at_once_puts_the_organization_back(): void
    {
        config(['queue.default' => 'sync']);
        CountProjects::dispatch();
        $this->assertSame($this->org->id, TenantContext::current()->id());
        try {
            CountProjects::dispatch(null, fail: true);
        } catch (\RuntimeException) {
        }
        $this->assertSame($this->org->id, TenantContext::current()->id());
    }

    public function test_a_job_cannot_load_a_model_of_another_organization(): void
    {
        config(['queue.default' => 'database']);
        $foreign = Project::factory()->create(['organization_id' => $this->other->id]);
        CountProjects::dispatch($foreign);

        // The worker runs inside this process; after many tests that holds more than the 128 MB at which a worker stops.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096]);
        $this->assertSame([], array_filter(CountProjects::$seen, fn ($entry) => $entry[0] !== 'failed'));
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    // Validation ----------------------------------------------------------------------

    public function test_exists_and_unique_rules_look_inside_the_organization(): void
    {
        $own = Project::factory()->create(['project_code' => 'OWN']);
        $foreign = Project::factory()->create(['organization_id' => $this->other->id, 'project_code' => 'FOREIGN']);
        $outsider = OrganizationMember::factory()->create(['organization_id' => $this->other->id]);
        $former = $this->member(attributes: ['status' => MembershipStatus::Removed]);
        $passes = fn ($value, $rule) => Validator::make(['x' => $value], ['x' => [$rule]])->passes();

        $this->assertTrue($passes($own->id, TenantRule::exists(Project::class)));
        $this->assertFalse($passes($foreign->id, TenantRule::exists(Project::class)));
        $this->assertFalse($passes('OWN', TenantRule::unique(Project::class, 'project_code')));
        $this->assertTrue($passes('OWN', TenantRule::unique(Project::class, 'project_code')->ignore($own)));
        $this->assertTrue($passes('FOREIGN', TenantRule::unique(Project::class, 'project_code')));
        $this->assertTrue($passes($this->owner->user_id, TenantRule::memberUser()));
        $this->assertFalse($passes($outsider->user_id, TenantRule::memberUser()));
        $this->assertFalse($passes($former->user_id, TenantRule::memberUser()));
    }

    public function test_leaving_an_organization_ends_the_project_memberships_there(): void
    {
        $project = Project::factory()->create(['name' => 'Buriganga']);
        $member = $this->member();
        $project->members()->attach($member->user_id, ['member_role' => 'researcher']);
        $elsewhere = Project::factory()->create(['organization_id' => $this->other->id]);
        $this->inOrganization($this->other, fn () => $elsewhere->members()->attach($member->user_id, ['member_role' => 'researcher']));

        $this->actAs($this->owner);
        $this->deleteJson($this->url("/members/{$member->id}"))->assertOk();
        $this->assertSame(0, ProjectMember::query()->count());
        $this->assertSame(1, $this->inOrganization($this->other, fn () => ProjectMember::query()->count()));
        $this->assertSame(['Buriganga'], $this->lastLog('member_removed')->old_values['projects']);
    }
}

class CountProjects implements ShouldQueue
{
    use Dispatchable, Queueable, SerializesModels;

    /** @var list<array<int, mixed>> */
    public static array $seen = [];

    public function __construct(public ?Project $project = null, public bool $fail = false) {}

    public function handle(): void
    {
        try {
            $names = Project::query()->pluck('name')->all();
        } catch (TenancyException $e) {
            self::$seen[] = [TenantContext::current()->id(), $e::class, $this->project?->name];
            throw $e;
        }
        self::$seen[] = [TenantContext::current()->id(), $names, $this->project?->name];

        if ($this->fail) {
            throw new \RuntimeException('x');
        }
    }

    public function failed(): void
    {
        self::$seen[] = ['failed', TenantContext::current()->id()];
    }
}
