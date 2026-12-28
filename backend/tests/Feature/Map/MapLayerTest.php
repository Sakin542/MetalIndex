<?php

namespace Tests\Feature\Map;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Jobs\ImportMapLayer;
use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Models\Organization;
use App\Models\Project;
use App\Services\Map\LayerUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class MapLayerTest extends MapTestCase
{
    private const SOURCE = ['source' => 'Field work', 'license' => 'CC BY 4.0', 'attribution' => 'River team'];

    public function test_who_may_upload(): void
    {
        foreach ([[$this->manager, 201], [$this->researcher, 201], [$this->analyst, 403], [$this->viewer, 403], [$this->reviewer, 403], [$this->newcomer(), 404]] as [$user, $status]) {
            $this->actingAs($user);
            $this->upload()->assertStatus($status);
        }
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            $this->actingAs($this->manager);
            $this->upload()->assertConflict();
        }
    }

    public function test_a_draft_needs_its_source_before_others_see_it(): void
    {
        $this->actingAs($this->researcher);
        $draft = $this->upload()->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.features_count', 1)->assertJsonPath('data.upload.fields', ['name', 'depth'])->json('data');
        $this->assertSame([90.4074423, 23.7104123, 90.4074423, 23.7104123], $draft['bounds']);
        $path = "/map/layers/{$draft['id']}";
        $this->ask('POST', "{$path}/publish")->assertUnprocessable()->assertJsonValidationErrors(['source', 'license', 'attribution']);
        $this->shapes($draft['id'])->assertOk()->assertJsonPath('meta.shown', 1);
        $this->actingAs($this->viewer);
        $this->ask('GET', $path)->assertNotFound();
        $this->shapes($draft['id'])->assertNotFound();
        $this->assertNotContains('Wells', $this->ask('GET', "{$this->path}/map/layers")->json('data.*.name'));

        $this->actingAs($this->researcher);
        $this->ask('PUT', $path, [...self::SOURCE, 'version' => $draft['version'], 'name_field' => 'depth', 'color' => '#AA3300'])->assertOk()->assertJsonPath('data.style.color', '#aa3300');
        $this->ask('POST', "{$path}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->ask('PUT', $path, ['license' => '', 'version' => $this->version2($draft['id'])])->assertUnprocessable();
        $this->ask('PUT', $path, ['name' => 'Old form', 'version' => $draft['version']])->assertConflict();
        $this->actingAs($this->viewer);
        $this->shapes($draft['id'])->assertOk()->assertJsonPath('data.features.0.properties.name', '30');
        $this->assertSame(['layer_uploaded', 'layer_updated', 'layer_published'], DB::table('activity_logs')->where('module', 'map')->orderBy('id')->pluck('action')->all());
    }

    private function version2(int $id): int
    {
        return MapLayer::query()->findOrFail($id)->version;
    }

    public function test_who_may_change_archive_and_discard(): void
    {
        $id = $this->published();
        $edit = ['name' => 'Renamed', 'version' => $this->version2($id)];
        foreach ([$this->researcher, $this->analyst, $this->viewer] as $user) {
            $this->actingAs($user);
            $this->ask('PUT', "/map/layers/{$id}", $edit)->assertForbidden();
            $this->ask('POST', "/map/layers/{$id}/archive")->assertForbidden();
        }
        $this->actingAs($this->manager);
        $this->ask('DELETE', "/map/layers/{$id}")->assertUnprocessable();
        $this->ask('POST', "/map/layers/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->actingAs($this->viewer);
        $this->shapes($id)->assertNotFound();
        $this->actingAs($this->manager);
        $this->ask('POST', "/map/layers/{$id}/restore")->assertOk();
        // The researcher changes and discards what is theirs.
        $this->actingAs($this->researcher);
        $own = $this->upload()->json('data.id');
        $this->ask('DELETE', "/map/layers/{$own}")->assertOk();
        $this->assertDatabaseMissing('map_layers', ['id' => $own]);
        $this->assertCount(1, Storage::disk('local')->allFiles("organizations/{$this->org->id}/map-layers"));
        $this->setStatus('on_hold');
        $this->actingAs($this->manager);
        $this->ask('PUT', "/map/layers/{$id}", $edit)->assertConflict();
        $this->shapes($id)->assertOk();
    }

    public function test_layers_stay_in_their_project_and_organization(): void
    {
        $id = $this->published();
        $strangers = [$this->newcomer(), $this->user(UserRole::ProjectManager)];
        foreach ($strangers as $user) {
            $this->actingAs($user);
            foreach (['', '/features?bbox=90,23,91,24&zoom=16'] as $path) {
                $this->ask('GET', "/map/layers/{$id}{$path}")->assertNotFound();
            }
            $this->ask('GET', "/map/layers/{$id}/tiles/7/96/55")->assertNotFound();
            $this->ask('PUT', "/map/layers/{$id}", ['name' => 'x', 'version' => 1])->assertNotFound();
            $this->ask('DELETE', "/map/layers/{$id}")->assertNotFound();
            foreach (['file', 'publish', 'archive', 'restore'] as $action) {
                $this->ask('POST', "/map/layers/{$id}/{$action}")->assertNotFound();
            }
        }
        $owner = $this->user(UserRole::ProjectManager);
        $other = Organization::factory()->create();
        $this->member(OrganizationRole::Owner, $other, user: $owner);
        $this->actingAs($owner);
        $this->ask('GET', "/map/layers/{$id}", organization: $other->id)->assertNotFound();
        $this->assertSame([], $this->ask('GET', '/map/layers', organization: $other->id)->assertOk()->json('data'));
        // Another project of the same person does not get it either.
        $this->actingAs($this->manager);
        $second = Project::factory()->create();
        $second->members()->attach($this->manager->id, ['member_role' => 'manager']);
        $this->assertNotContains($id, $this->ask('GET', "/projects/{$second->id}/map/layers")->assertOk()->json('data.*.id'));
        $this->assertContains($id, $this->ask('GET', '/map/layers')->json('data.*.id'));
    }

    public function test_files_that_cannot_be_used(): void
    {
        $this->actingAs($this->manager);
        $file = fn (string $name, string $content) => UploadedFile::fake()->createWithContent($name, $content);
        $this->upload(file: $file('roads.zip', 'PK'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload(file: UploadedFile::fake()->create('big.geojson', 21 * 1024))->assertUnprocessable()->assertJsonValidationErrors('file');
        config(['map.limits.upload_shapes' => 2]);
        $utm = '{"type":"FeatureCollection","crs":{"type":"name","properties":{"name":"EPSG:32646"}},"features":[{"type":"Feature","properties":{},"geometry":{"type":"Point","coordinates":[235000,2623000]}}]}';
        $point = [['type' => 'Point', 'coordinates' => [90, 23]]];
        foreach ([[$file('utm.geojson', $utm), 'coordinate system'], [$file('x.geojson', 'not a map'), 'not a GeoJSON'], [$file('x.kml', '<!DOCTYPE kml [<!ENTITY a "b">]><kml/>'), 'not a KML'],
            [$this->geojson([$point, $point, $point]), 'more than 2 shapes'], [$this->geojson([[['type' => 'Point', 'coordinates' => [500, 23]]]]), 'outside the Earth']] as [$bad, $message]) {
            $answer = $this->upload(file: $bad)->assertCreated()->assertJsonPath('data.upload.status', 'failed')->json('data');
            $this->assertStringContainsString($message, $answer['upload']['message']);
            $this->ask('PUT', "/map/layers/{$answer['id']}", [...self::SOURCE, 'version' => $answer['version']])->assertOk();
            $this->ask('POST', "/map/layers/{$answer['id']}/publish")->assertUnprocessable();
        }
        $this->assertSame(0, DB::table('map_features')->count());
    }

    public function test_a_bad_new_file_keeps_the_layer(): void
    {
        $id = $this->published();
        $send = fn (UploadedFile $file) => $this->post(self::API."/map/layers/{$id}/file", ['file' => $file], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
        $send(UploadedFile::fake()->createWithContent('x.geojson', '{"broken'))->assertOk()->assertJsonPath('data.upload.status', 'failed')->assertJsonPath('data.version_number', 1);
        $this->shapes($id)->assertJsonPath('data.features.0.properties.name', 'Well 1');
        $send($this->geojson([[['type' => 'Point', 'coordinates' => [90.5, 23.5]], ['name' => 'Well 2']]]))->assertOk()->assertJsonPath('data.version_number', 3);
        $this->assertSame(['Well 2'], $this->shapes($id)->json('data.features.*.properties.name'));
    }

    public function test_large_files_are_read_by_the_queue_and_text_stays_text(): void
    {
        Queue::fake();
        config(['map.limits.upload_direct_mb' => 0]);
        $this->actingAs($this->manager);
        $evil = '<img src=x onerror=alert(1)>';
        $id = $this->upload(file: $this->geojson([[['type' => 'Point', 'coordinates' => [90.5, 23.5]], ['name' => $evil, 'list' => ['a' => 1]]]]))->assertCreated()->assertJsonPath('data.upload.status', 'waiting')->json('data.id');
        Queue::assertPushed(ImportMapLayer::class, 1);
        $version = MapLayerVersion::query()->where('map_layer_id', $id)->firstOrFail();
        app(LayerUploads::class)->process($version);
        $this->ask('GET', "/map/layers/{$id}")->assertJsonPath('data.upload.status', 'ready');
        // Sent as it is, as JSON; the pages show it as text.
        $this->shapes($id)->assertHeader('Content-Type', 'application/json')->assertHeader('X-Content-Type-Options', 'nosniff')->assertJsonPath('data.features.0.properties', ['name' => $evil]);
    }

    public function test_shared_shapes_may_be_kept_by_the_browser_and_private_ones_not(): void
    {
        $system = $this->country();
        $own = $this->published();
        $this->shapes($system->id)->assertHeader('Cache-Control', 'no-store, private');
        $header = fn (int $id, int $version) => $this->ask('GET', "/map/layers/{$id}/features?bbox=90,23,91,24&zoom=8&v={$version}")->assertOk()->headers->get('Cache-Control');
        $this->assertSame('max-age=86400, private', $header($system->id, $system->current_version_id));
        $this->assertSame('no-store, private', $header($own, MapLayer::query()->findOrFail($own)->current_version_id));
    }

    public function test_only_platform_administrators_manage_system_layers(): void
    {
        $layer = $this->country();
        foreach ([$this->manager, $this->viewer] as $user) {
            $this->actingAs($user);
            $this->ask('GET', '/system-map-layers')->assertForbidden();
            $this->ask('PUT', '/system-map-layers/admin_country', ['status' => 'archived'])->assertForbidden();
            $this->ask('PUT', "/map/layers/{$layer->id}", ['name' => 'Mine', 'version' => $layer->version])->assertForbidden();
            $this->ask('POST', "/map/layers/{$layer->id}/archive")->assertForbidden();
            $this->ask('GET', "/map/layers/{$layer->id}")->assertOk()->assertJsonPath('data.can', ['update' => false, 'archive' => false]);
        }
        $this->actingAs($this->user(UserRole::Admin));
        $this->ask('GET', '/system-map-layers')->assertOk()->assertJsonPath('data.0.code', 'admin_country');
        $this->ask('PUT', '/system-map-layers/admin_country', ['status' => 'archived'])->assertOk();
        $this->actingAs($this->viewer);
        $this->ask('GET', "/map/layers/{$layer->id}")->assertNotFound();
        $this->assertDatabaseHas('activity_logs', ['action' => 'system_layer_archived']);
    }

    public function test_a_layer_hidden_by_the_zoom_says_so(): void
    {
        $layer = $this->system('admin_union', [['geometry' => self::box(90, 23, 91, 24)]], ['min_zoom' => 10]);
        $this->actingAs($this->viewer);
        $this->shapes($layer->id, zoom: 9)->assertJsonPath('meta.hidden_by_zoom', true)->assertJsonPath('data.features', []);
        $this->shapes($layer->id, zoom: 10)->assertJsonPath('meta.hidden_by_zoom', false)->assertJsonPath('meta.shown', 1);
    }
}
