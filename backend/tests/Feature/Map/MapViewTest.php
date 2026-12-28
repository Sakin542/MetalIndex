<?php

namespace Tests\Feature\Map;

use App\Models\MapView;

class MapViewTest extends MapTestCase
{
    private const STATE = ['latitude' => 23.7, 'longitude' => 90.4, 'zoom' => 11, 'base' => 'street', 'layers' => [['id' => 3, 'opacity' => 0.6]], 'overlays' => ['study_areas'], 'filters' => ['site_type' => 'river']];

    private function save(array $values = [])
    {
        return $this->ask('POST', '/map/views', ['name' => 'River bend', 'project_id' => $this->project->id, 'state' => self::STATE, ...$values]);
    }

    public function test_everybody_has_their_own_views(): void
    {
        $this->actingAs($this->viewer);
        $id = $this->save()->assertCreated()->assertJsonPath('data.state.layers.0.opacity', 0.6)->json('data.id');
        $this->save(['project_id' => null, 'name' => 'All'])->assertCreated();
        $this->assertSame(['River bend'], $this->ask('GET', "/map/views?project_id={$this->project->id}")->json('data.*.name'));
        $this->assertSame(['All'], $this->ask('GET', '/map/views')->json('data.*.name'));
        $this->ask('PUT', "/map/views/{$id}", ['name' => 'Bend'])->assertOk()->assertJsonPath('data.name', 'Bend');
        $this->actingAs($this->manager);
        $this->assertSame([], $this->ask('GET', "/map/views?project_id={$this->project->id}")->json('data'));
        $this->ask('PUT', "/map/views/{$id}", ['name' => 'Mine'])->assertNotFound();
        $this->ask('DELETE', "/map/views/{$id}")->assertNotFound();
    }

    public function test_only_managers_share_and_only_with_the_project(): void
    {
        $this->actingAs($this->researcher);
        $this->save(['is_shared' => true])->assertForbidden();
        $this->actingAs($this->manager);
        $this->save(['is_shared' => true, 'project_id' => null])->assertUnprocessable();
        $id = $this->save(['is_shared' => true])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('activity_logs', ['action' => 'map_view_shared']);
        $this->actingAs($this->viewer);
        $this->ask('GET', "/map/views?project_id={$this->project->id}")->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.can_change', false)->assertJsonPath('meta.can_share', false);
        $this->ask('DELETE', "/map/views/{$id}")->assertForbidden();
        // A shared view is no way into the project.
        $this->actingAs($this->newcomer());
        $this->assertSame([], $this->ask('GET', "/map/views?project_id={$this->project->id}")->json('data'));
        $this->ask('GET', "{$this->path}/map/sites?bbox=90,23,91,24&zoom=9")->assertNotFound();
        $this->save()->assertNotFound();
        $this->setStatus('completed');
        $this->actingAs($this->manager);
        $this->save(['is_shared' => true])->assertConflict();
        $this->save()->assertCreated();
    }

    public function test_only_known_keys_are_kept(): void
    {
        $this->actingAs($this->viewer);
        $this->save(['state' => [...self::STATE, 'sites' => [['name' => 'secret']]]])->assertUnprocessable();
        $this->save(['state' => [...self::STATE, 'zoom' => 99]])->assertUnprocessable();
        $this->assertSame(0, MapView::query()->count());
    }

    public function test_an_export_is_written_down_without_a_place(): void
    {
        $this->actingAs($this->viewer);
        $this->ask('POST', '/map/exports', ['format' => 'png', 'project_id' => $this->project->id])->assertOk();
        $this->ask('POST', '/map/exports', ['format' => 'exe'])->assertUnprocessable();
        $this->assertDatabaseHas('activity_logs', ['action' => 'map_exported', 'description' => 'Exported the map of River study as PNG', 'new_values' => null]);
    }
}
