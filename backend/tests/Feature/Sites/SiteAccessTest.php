<?php

namespace Tests\Feature\Sites;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\SiteNote;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Who may do what with sites, and what nobody outside a project gets to see. */
class SiteAccessTest extends SiteTestCase
{
    private SamplingSite $place;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->place = $this->site(['access_directions' => 'secret path', 'site_code' => 'MINE']);
    }

    private function note(string $category = 'general', ?User $author = null, ?SamplingSite $site = null, string $body = 'text'): SiteNote
    {
        $site ??= $this->place;

        return $this->inOrganization(Organization::query()->find($site->organization_id), fn () => SiteNote::query()->create(['sampling_site_id' => $site->id, 'author_id' => ($author ?? $this->researcher)->id, 'category' => $category, 'body' => $body]));
    }

    /** Every endpoint of one site: [method, path, body, status when it is allowed]. @return array<string, array{string, string, array<string, mixed>, int}> */
    private function calls(SamplingSite $site): array
    {
        $at = "/sites/{$site->id}";

        return [
            'view' => ['GET', $at, [], 200], 'depths' => ['GET', "{$at}/depths", [], 200], 'history' => ['GET', "{$at}/history", [], 200], 'photos' => ['GET', "{$at}/photos", [], 200], 'notes' => ['GET', "{$at}/notes", [], 200],
            'add note' => ['POST', "{$at}/notes", ['category' => 'general', 'body' => 'x'], 201], 'add photo' => ['POST', "{$at}/photos", ['photo' => UploadedFile::fake()->image('a.jpg', 20, 20)], 201],
            'update' => ['PUT', $at, ['version' => $site->version, 'site_name' => $site->site_name], 200], 'save depths' => ['PUT', "{$at}/depths", ['version' => $site->version, 'depths' => []], 200],
            'archive' => ['POST', "{$at}/archive", [], 200], 'restore' => ['POST', "{$at}/restore", [], 200], 'delete' => ['DELETE', $at, ['code' => $site->site_code], 200],
        ];
    }

    public function test_what_each_role_may_do(): void
    {
        $look = ['view', 'depths', 'history', 'photos', 'notes'];
        $work = [...$look, 'add note', 'add photo', 'update', 'save depths'];
        $everything = [...$work, 'archive', 'restore', 'delete'];

        foreach (['viewer' => $look, 'analyst' => $look, 'reviewer' => $look, 'researcher' => $work, 'manager' => $everything] as $role => $allowed) {
            $this->actAs($this->{$role});
            $can = $this->ask('GET', "/sites/{$this->place->id}")->json('data.can');
            $this->assertSame([in_array('update', $allowed, true), in_array('archive', $allowed, true), in_array('delete', $allowed, true)], [$can['update'], $can['archive'], $can['delete']], $role);

            foreach ($this->calls($this->place->refresh()) as $name => [$method, $path, $body, $status]) {
                $this->assertSame(in_array($name, $allowed, true) ? $status : 403, $this->ask($method, $path, $body)->status(), "{$role}: {$name}");
            }
            $create = in_array('update', $allowed, true);
            $this->ask('POST', "{$this->path}/sites", [...self::SITE, 'latitude' => 10 + strlen($role)])->assertStatus($create ? 201 : 403);
            $this->ask('POST', "{$this->path}/sites/import", ['sites' => [['id' => 'a', 'name' => 'x', 'lat' => 1, 'lng' => 1]], 'preview' => true])->assertStatus($create ? 200 : 403);
            $this->ask('GET', "{$this->path}/sites")->assertOk()->assertJsonPath('meta.can_create', $create);
            $this->ask('GET', $this->path)->assertJsonPath('data.can.add_sites', $create);
        }
    }

    public function test_nobody_outside_the_project_or_the_organization_finds_anything(): void
    {
        $other = Organization::factory()->create();
        $hidden = SamplingSite::factory()->create(['site_name' => 'hidden', 'site_code' => 'H']);
        $foreign = $this->inOrganization($other, fn () => SamplingSite::factory()->create(['site_name' => 'hidden', 'site_code' => 'F']));
        $photoOf = fn (SamplingSite $site) => $this->inOrganization(Organization::query()->find($site->organization_id), fn () => Attachment::factory()->create([
            'project_id' => $site->project_id, 'attachable_type' => 'sampling_site', 'attachable_id' => $site->id, 'thumbnail_path' => 'x', 'file_path' => "x{$site->id}", 'file_category' => 'image',
        ]));
        $this->actAs($this->manager);
        $missing = $this->ask('GET', '/sites/999999')->assertNotFound()->json();

        foreach ([$hidden, $foreign] as $site) {
            [$note, $photo] = [$this->note(site: $site), $photoOf($site)];
            $before = [DB::table('sampling_sites')->get(), DB::table('site_notes')->get(), DB::table('attachments')->get()];
            foreach ($this->calls($site) as $name => [$method, $path, $body]) {
                $this->assertSame($missing, $this->ask($method, $path, $body)->assertNotFound()->json(), $name);
            }
            foreach ([
                // Through their own address, and through a site of the person.
                ...array_merge(...array_map(fn (int $id) => [['PUT', "/sites/{$id}/notes/{$note->id}"], ['DELETE', "/sites/{$id}/notes/{$note->id}"], ['PUT', "/sites/{$id}/photos/{$photo->id}"], ['DELETE', "/sites/{$id}/photos/{$photo->id}"], ['GET', "/sites/{$id}/photos/{$photo->id}/image"], ['GET', "/sites/{$id}/photos/{$photo->id}/image?size=thumb"]], [$site->id, $this->place->id])),
                ['GET', "/projects/{$site->project_id}/sites"], ['POST', "/projects/{$site->project_id}/sites"], ['GET', "/projects/{$site->project_id}/sites/check?latitude=1&longitude=1"], ['POST', "/projects/{$site->project_id}/sites/import"],
                ['GET', "/attachments/{$photo->id}/link"], ['GET', "/attachments?type=sampling_site&id={$site->id}"],
            ] as [$method, $path]) {
                $this->ask($method, $path, ['body' => 'x', 'category' => 'general', ...self::SITE])->assertNotFound();
            }
            $this->ask('GET', "/sites?project_id={$site->project_id}")->assertJsonCount(0, 'data');
            $this->assertEquals($before, [DB::table('sampling_sites')->get(), DB::table('site_notes')->get(), DB::table('attachments')->get()]);
        }
        $this->ask('GET', '/sites')->assertJsonPath('meta.total', 1)->assertDontSee('hidden');
        $this->ask('GET', '/sites/points')->assertJsonPath('meta.total', 1)->assertDontSee('hidden');
        foreach (['csv', 'geojson'] as $format) {
            $this->assertStringNotContainsString('hidden', $this->ask('GET', "/sites/export?format={$format}")->assertOk()->streamedContent());
        }
        $this->ask('GET', '/sites/import-template')->assertOk();
    }

    public function test_viewers_get_no_access_or_safety_information(): void
    {
        foreach (['general' => 'open text', 'access' => 'secret gate', 'safety' => 'secret dogs'] as $category => $body) {
            $this->actAs($this->researcher);
            $this->ask('POST', "/sites/{$this->place->id}/notes", ['category' => $category, 'body' => $body])->assertCreated();
        }
        $this->ask('PUT', "/sites/{$this->place->id}", ['version' => 1, 'access_directions' => 'secret bridge', 'land_use' => 'Farm'])->assertOk();
        $urls = ["/sites/{$this->place->id}", "/sites/{$this->place->id}/notes", "/sites/{$this->place->id}/history", '/sites', "{$this->path}/sites"];

        $all = implode('', array_map(fn ($url) => $this->ask('GET', $url)->assertOk()->content(), $urls));
        foreach (['secret gate', 'secret dogs', 'secret bridge', '(access)'] as $text) {
            $this->assertStringContainsString($text, $all);
        }
        $safety = SiteNote::query()->where('category', 'safety')->value('id');
        $this->actAs($this->viewer);
        foreach ($urls as $url) {
            $this->assertDoesNotMatchRegularExpression('/secret|\(access\)|\(safety\)/', $this->ask('GET', $url)->assertOk()->content(), $url);
        }
        $this->ask('GET', "/sites/{$this->place->id}/notes")->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'open text');
        $this->ask('PUT', "/sites/{$this->place->id}/notes/{$safety}", ['body' => 'x'])->assertNotFound();
        foreach (['csv', 'geojson'] as $format) {
            $this->assertStringNotContainsString('secret', $this->ask('GET', "/sites/export?format={$format}")->assertOk()->streamedContent());
        }
    }

    public function test_sites_of_a_stopped_project_can_only_be_read(): void
    {
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            foreach ([$this->manager, User::query()->find($this->owner->user_id)] as $person) {
                $this->actAs($person);
                foreach ($this->calls($this->place->refresh()) as $name => [$method, $path, $body, $code]) {
                    $this->assertSame($method === 'GET' ? $code : 409, $this->ask($method, $path, $body)->status(), "{$status}: {$name}");
                }
                $this->ask('POST', "{$this->path}/sites", self::SITE)->assertConflict();
                $this->ask('POST', "{$this->path}/sites/import", ['sites' => [['id' => 'a']]])->assertConflict();
                $this->ask('POST', '/attachments', ['type' => 'sampling_site', 'id' => $this->place->id, 'file' => UploadedFile::fake()->createWithContent('a.csv', 'a')])->assertConflict();
                $this->ask('GET', "/sites/{$this->place->id}")->assertJsonPath('data.can', ['update' => false, 'archive' => false, 'restore' => false, 'delete' => false]);
            }
        }
        // Samples of a project on hold are not affected.
        $this->setStatus('on_hold');
        $this->actAs($this->researcher);
        $this->ask('POST', '/samples', ['project_id' => $this->project->id, 'sampling_site_id' => $this->place->id, 'sample_type' => 'soil', 'collection_date' => '2026-01-01'])->assertCreated();
    }

    public function test_notes_belong_to_their_author_and_managers_can_remove_them(): void
    {
        $note = $this->note();
        $at = "/sites/{$this->place->id}/notes/{$note->id}";
        $colleague = $this->newcomer($this->user(UserRole::Researcher));
        $this->project->members()->attach($colleague->id, ['member_role' => 'researcher']);

        $this->actAs($colleague);
        $this->ask('GET', "/sites/{$this->place->id}/notes")->assertJsonPath('data.0.can', ['update' => false, 'pin' => false, 'delete' => false]);
        $this->ask('PUT', $at, ['body' => 'Mine now'])->assertForbidden();
        $this->ask('DELETE', $at)->assertForbidden();

        $this->actAs($this->researcher);
        $this->ask('PUT', $at, ['is_pinned' => true])->assertOk()->assertJsonPath('data.edited_at', null);
        $edited = $this->ask('PUT', $at, ['body' => '<script>alert(1)</script>'])->assertOk()->assertJsonPath('data.body', '<script>alert(1)</script>');
        $this->assertNotNull($edited->json('data.edited_at'));

        $this->actAs($this->manager);
        $this->ask('PUT', $at, ['body' => 'Changed'])->assertForbidden();
        $this->ask('PUT', $at, ['is_pinned' => false])->assertOk();
        $this->ask('DELETE', $at)->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'site_note_removed', 'user_id' => $this->manager->id, 'subject_id' => $this->place->id]);
        // The text itself is not copied into the log.
        $this->assertStringNotContainsString('alert', DB::table('activity_logs')->get()->toJson());
    }

    public function test_a_project_of_another_site_cannot_be_chosen_later(): void
    {
        $second = Project::factory()->create();
        $second->members()->attach($this->manager->id, ['member_role' => 'manager']);
        $this->actAs($this->manager);
        $this->ask('PUT', "/sites/{$this->place->id}", ['version' => 1, 'project_id' => $second->id, 'organization_id' => 5, 'created_by' => 1])->assertOk();
        $this->assertSame($this->project->id, $this->place->refresh()->project_id);
    }
}
