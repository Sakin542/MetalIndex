<?php

namespace Tests\Feature\Map;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SamplingSite;
use Illuminate\Support\Facades\DB;

class MapSitesTest extends MapTestCase
{
    private const ALL = 'bbox=89,22,92,25';

    /** Three close together, two at the same place, one alone; and one in a project the team does not see. */
    private function sites(): Project
    {
        foreach ([[23.71, 90.40], [23.711, 90.401], [23.712, 90.402], [23.3, 90.8], [23.3, 90.8], [23.9, 90.1]] as [$lat, $lng]) {
            $this->site(['latitude' => $lat, 'longitude' => $lng, 'site_type' => 'river']);
        }
        $hidden = Project::factory()->create();
        SamplingSite::factory()->create(['project_id' => $hidden->id, 'latitude' => 23.71, 'longitude' => 90.40]);

        return $hidden;
    }

    private function counts(array $answer): int
    {
        return count($answer['data']['sites']) + array_sum(array_column($answer['data']['clusters'], 'count'));
    }

    public function test_at_the_closest_zoom_every_group_can_be_spread_out(): void
    {
        // About 5 m apart: too near for two marks, too far for "one place".
        $this->site(['latitude' => 23.71000, 'longitude' => 90.40000]);
        $this->site(['latitude' => 23.71004, 'longitude' => 90.40003]);
        $this->actingAs($this->viewer);

        $this->assertNull($this->ask('GET', '/map/sites?'.self::ALL.'&zoom=15')->json('data.clusters.0.sites'));
        $closest = $this->ask('GET', '/map/sites?'.self::ALL.'&zoom=19')->assertOk()->json('data');
        $this->assertCount(2, $closest['clusters'][0]['sites'] ?? $closest['sites']);
    }

    public function test_the_numbers_are_those_of_the_sites_the_person_sees(): void
    {
        $this->sites();
        $this->actingAs($this->viewer);
        foreach ([5, 8, 11, 14, 18] as $zoom) {
            $answer = $this->ask('GET', '/map/sites?'.self::ALL."&zoom={$zoom}")->assertOk()->json();
            $this->assertSame([6, 6], [$answer['meta']['total'], $this->counts($answer)], "zoom {$zoom}");
        }
        // Zoomed in, only those at one place stay together, and they come with their names.
        $this->assertCount(4, $answer['data']['sites']);
        $this->assertSame(2, $answer['data']['clusters'][0]['count']);
        $this->assertCount(2, $answer['data']['clusters'][0]['sites']);

        // The administrator of the organization sees the hidden project as well.
        $this->actingAs($this->newcomer(role: \App\Enums\OrganizationRole::Admin));
        $this->ask('GET', '/map/sites?'.self::ALL.'&zoom=8')->assertJsonPath('meta.total', 7);
        $this->ask('GET', "{$this->path}/map/sites?".self::ALL.'&zoom=8')->assertJsonPath('meta.total', 6);
    }

    public function test_filters_the_shown_part_and_no_grouping(): void
    {
        $this->sites();
        SamplingSite::query()->where('latitude', 23.9)->firstOrFail()->update(['site_type' => 'lake', 'site_status' => 'planned']);
        $this->actingAs($this->analyst);
        $total = fn (string $query) => $this->ask('GET', "/map/sites?zoom=9&{$query}")->assertOk()->json('meta.total');
        $this->assertSame(1, $total(self::ALL.'&site_type=lake'));
        $this->assertSame(1, $total(self::ALL.'&site_status=planned'));
        $this->assertSame(0, $total(self::ALL.'&from=2099-01-01'));
        $this->assertSame(3, $total('bbox=90.3,23.6,90.5,23.8'));
        $plain = $this->ask('GET', '/map/sites?zoom=9&group=0&'.self::ALL)->assertOk();
        $this->assertCount(6, $plain->json('data.sites'));
        $this->assertSame([], $plain->json('data.clusters'));
        config(['map.limits.markers' => 4]);
        $this->ask('GET', '/map/sites?zoom=9&group=0&'.self::ALL)->assertJsonPath('meta.truncated', true)->assertJsonPath('meta.shown', 4)->assertJsonPath('meta.total', 6);
        // The list and the export take the same filters.
        $this->ask('GET', '/sites?bbox=90.3,23.6,90.5,23.8')->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertCount(3, json_decode($this->ask('GET', '/sites/export?format=geojson&bbox=90.3,23.6,90.5,23.8')->assertOk()->streamedContent(), true)['features']);
    }

    public function test_wrong_requests_and_strangers(): void
    {
        $hidden = $this->sites();
        $other = Organization::factory()->create();
        $this->actingAs($this->viewer);
        $this->ask('GET', '/map/sites?zoom=9')->assertUnprocessable();
        $this->ask('GET', '/map/sites?bbox=1,2,3&zoom=9')->assertUnprocessable();
        $this->ask('GET', '/map/sites?'.self::ALL.'&zoom=99')->assertUnprocessable();
        foreach (['sites?zoom=9&'.self::ALL, 'extent', 'overlays', 'layers'] as $path) {
            $this->ask('GET', "/projects/{$hidden->id}/map/{$path}")->assertNotFound();
            $this->ask('GET', "{$this->path}/map/{$path}", organization: $other->id)->assertNotFound();
        }
        $this->ask('GET', '/map/sites?'.self::ALL."&zoom=9&project_id={$hidden->id}")->assertJsonPath('meta.total', 0);
        // Not in the project at all: an empty organization map, no numbers of others.
        $this->actingAs($this->newcomer());
        $this->ask('GET', '/map/sites?'.self::ALL.'&zoom=9')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->user(UserRole::Researcher));
        $this->ask('GET', '/map/sites?'.self::ALL.'&zoom=9')->assertNotFound();
    }

    public function test_study_areas_and_open_points_of_plans(): void
    {
        $area = $this->project->studyArea()->firstOrFail();
        $area->update(['boundary' => self::box(90.3, 23.6, 90.5, 23.8)]);
        $this->actingAs($this->researcher);
        $this->ask('GET', '/map/overlays')->assertOk()->assertJsonPath('data.study_areas.0.project.name', 'River study')->assertJsonPath('data.points', []);
        $this->ask('GET', "{$this->path}/map/overlays")->assertOk()->assertJsonCount(1, 'data.study_areas');
        $this->actingAs($this->newcomer());
        $this->ask('GET', '/map/overlays')->assertOk()->assertJsonCount(0, 'data.study_areas');
    }

    public function test_ten_thousand_sites_answer_fast(): void
    {
        mt_srand(12);
        $row = $this->site()->getAttributes();
        unset($row['id'], $row['location']);
        $rows = [];
        for ($i = 0; $i < 9999; $i++) {
            $rows[] = [...$row, 'site_code' => "SPEED-{$i}", 'latitude' => 23 + mt_rand(0, 999999) / 1e6, 'longitude' => 90 + mt_rand(0, 999999) / 1e6];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            SamplingSite::query()->toBase()->insert($chunk);
        }
        $this->actingAs($this->viewer);
        $report = [];
        foreach (['/map/sites?bbox=89,22,92,25&zoom=7', '/map/sites?bbox=90,23,91,24&zoom=10', '/map/sites?bbox=90.4,23.4,90.5,23.5&zoom=14', '/map/sites?bbox=90,23,91,24&zoom=10&group=0', '/sites?bbox=90,23,91,24&per_page=50'] as $path) {
            DB::enableQueryLog();
            $start = microtime(true);
            $answer = $this->ask('GET', $path)->assertOk();
            $time = microtime(true) - $start;
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            DB::flushQueryLog();
            $report[] = sprintf('%-52s %5d of %5d  %3d queries  %.0f ms', $path, $answer->json('meta.shown') ?? 50, $answer->json('meta.total'), $queries, $time * 1000);
            $this->assertLessThan(3, $time, $path);
            $this->assertLessThan(30, $queries, "{$path}: more queries than rows should need.");
        }
        getenv('MAP_REPORT') && fwrite(STDERR, "\n".implode("\n", $report)."\n");
    }

    public function test_sites_say_how_many_samples_they_have_and_can_be_found_by_them(): void
    {
        [$wet, $dry, $none] = [$this->site(['latitude' => 23.7, 'longitude' => 90.2]), $this->site(['latitude' => 23.3, 'longitude' => 90.8]), $this->site(['latitude' => 23.9, 'longitude' => 90.5])];
        foreach (['collected', 'stored', 'planned'] as $status) {
            $this->sample(['sampling_site_id' => $wet->id, 'status' => $status]);
        }
        $this->sample(['sampling_site_id' => $wet->id, 'qc_kind' => 'field_blank']);
        $this->sample(['sampling_site_id' => $dry->id, 'sample_type' => 'soil']);
        $this->actingAs($this->viewer);
        $found = fn (string $filter = '') => collect($this->ask('GET', '/map/sites?'.self::ALL."&zoom=18&{$filter}")->assertOk()->json('data.sites'))->pluck('samples_count', 'id')->sortKeys()->all();

        $this->assertSame([$wet->id => 2, $dry->id => 1, $none->id => 0], $found());
        $this->assertSame([$dry->id => 1], $found('sample_type=soil'));
        $this->assertSame([$wet->id => 1], $found('sample_status=planned'));
        $this->assertSame([$wet->id => 1], $found('sample_type=surface_water&sample_status=stored'));
        $this->assertSame([], $found('sample_type=soil&sample_status=stored'));
        $this->ask('GET', '/map/extent?sample_type=soil')->assertJsonPath('data.total', 1);
        // Analysts only count what went to a laboratory.
        $this->actingAs($this->analyst);
        $this->assertSame([$wet->id => 0, $dry->id => 0, $none->id => 0], $found());
    }
}
