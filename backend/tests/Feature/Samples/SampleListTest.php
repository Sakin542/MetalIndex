<?php

namespace Tests\Feature\Samples;

use App\Models\Project;
use App\Models\Sample;
use Illuminate\Support\Facades\DB;

class SampleListTest extends SampleTestCase
{
    /** @return list<int> */
    private function found(string $query): array
    {
        $ids = array_column($this->ask('GET', "/samples?{$query}")->assertOk()->json('data'), 'id');
        sort($ids);

        return $ids;
    }

    public function test_every_filter(): void
    {
        $other = $this->site(['site_name' => 'North canal']);
        $visit = $this->visits($this->approved())[0]['id'];
        $a = $this->add(['field_code' => 'B-1', 'collection_date' => '2026-06-01'])['id'];
        $b = $this->add(['sampling_site_id' => $other->id, 'sample_type' => 'surface_water', 'depth_top' => 50, 'depth_unit' => 'cm', 'collected_by' => $this->manager->id])['id'];
        $c = $this->add(['sample_type' => 'soil', 'depth_top' => 1, 'depth_bottom' => 2, 'depth_unit' => 'm', 'sampling_visit_id' => $visit])['id'];
        $d = $this->add(['qc_kind' => 'trip_blank'])['id'];
        $this->move(['id' => $c], 'stored')->assertOk();
        $code = Sample::query()->findOrFail($a)->sample_code;

        foreach ([
            "search={$code}" => [$a], 'search=b-1' => [$a], 'search=North' => [$b], 'search=%25' => [], "sampling_site_id={$other->id}" => [$b], "sampling_visit_id={$visit}" => [$c],
            'sample_type=water' => [$a, $b, $d], 'sample_type=soil' => [$c], 'status=stored' => [$c], 'status=stored,collected' => [$a, $b, $c, $d], 'qc_kind=trip_blank' => [$d], 'qc_kind=quality_control' => [$d],
            'from=2026-06-02' => [$b, $c, $d], 'to=2026-06-01' => [$a], 'depth_min=1' => [$c], 'depth_max=0.5' => [$b], "collected_by={$this->manager->id}" => [$b], "project_id={$this->project->id}&status=lost" => [],
        ] as $query => $expected) {
            $this->assertSame($expected, $this->found($query), $query);
        }
        $this->ask('GET', '/samples?status=nothing')->assertUnprocessable();
        $this->ask('GET', "/visits/{$visit}/samples")->assertOk()->assertJsonCount(1, 'data');
        $first = fn (string $sort) => $this->ask('GET', "/samples?sort={$sort}&direction=desc&per_page=1")->assertOk()->assertJsonPath('meta.last_page', 4)->json('data.0.id');
        $this->assertSame([$c, $c], [$first('depth'), $first('status')]);
        foreach (['sample_code', 'collected', 'site', 'holding_ends_at'] as $sort) {
            $first($sort);
        }
    }

    public function test_blanks_duplicates_and_plans_do_not_count_as_samples(): void
    {
        $normal = $this->add();
        $this->add(['qc_kind' => 'field_blank']);
        $this->add(['qc_kind' => 'field_duplicate', 'original_sample_id' => $normal['id']]);
        $this->add(['status' => 'planned']);
        $this->move($this->add(), 'cancelled', 'x');
        $this->move($this->add(), 'lost', 'x');
        $data = $this->ask('GET', "{$this->path}/samples/summary")->assertOk()->json('data');
        $this->assertSame([2, 1, 2, 3, 1], [$data['total'], $data['planned'], $data['quality_control'], $data['waiting'], $data['problems']]);
        $this->assertSame(['groundwater' => 2], $data['by_type']);
        $board = collect($this->ask('GET', '/samples/board')->assertOk()->json('data'))->pluck('count', 'status');
        $this->assertSame([1, 3, 1, 1], [$board['planned'], $board['collected'], $board['lost'], $board['cancelled']]);
        $this->assertCount(12, $board);
    }

    public function test_today_is_the_day_of_the_organization(): void
    {
        $this->travelTo('2026-06-14 20:00:00 UTC'); // 02:00 on the 15th in Dhaka
        $this->add(['collection_date' => '2026-06-15', 'collection_time' => '00:30']);
        $this->add(['collection_date' => '2026-06-14', 'collection_time' => '23:30']);
        $this->add(['collection_date' => '2026-06-14', 'collection_time' => '18:30', 'collected_timezone' => 'UTC']); // 00:30 in Dhaka
        $this->add(['collection_date' => '2026-06-15', 'collection_time' => null, 'time_unknown_reason' => 'x']);
        $this->ask('GET', '/samples/summary')->assertJsonPath('data.collected_today', 3)->assertJsonPath('data.today', '2026-06-15')->assertJsonPath('data.timezone', 'Asia/Dhaka');
        $this->assertCount(3, $this->found('collected=today'));
        $this->timezone('UTC');
        $this->ask('GET', '/samples/summary')->assertJsonPath('data.collected_today', 3)->assertJsonPath('data.today', '2026-06-14');
    }

    public function test_a_longer_list_takes_no_more_queries(): void
    {
        $visit = $this->visits($this->approved())[0]['id'];
        $count = function (string $path): int {
            $this->fresh();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ask('GET', $path)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->add(['sampling_visit_id' => $visit]);
        $paths = ['/samples', '/samples/board', '/samples/export'];
        array_map($count, $paths);
        $few = array_map($count, $paths);
        foreach (range(1, 12) as $i) {
            $this->add(['sampling_visit_id' => $visit, 'sampling_site_id' => $this->site()->id]);
        }
        $this->assertSame($few, array_map($count, $paths));
    }

    public function test_a_saved_filter_belongs_to_one_person(): void
    {
        $filter = $this->ask('POST', '/samples/filters', ['name' => 'My wells', 'query' => 'sample_type=groundwater&sort=site'])->assertCreated()->json('data');
        $this->ask('GET', '/samples/filters')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'My wells');
        $this->by($this->researcher)->ask('GET', '/samples/filters')->assertJsonCount(0, 'data');
        $this->ask('DELETE', "/samples/filters/{$filter['id']}")->assertNotFound();
        $this->by($this->manager)->ask('DELETE', "/samples/filters/{$filter['id']}")->assertOk();
    }

    public function test_the_export_has_the_filtered_rows_and_runs_no_formula(): void
    {
        $this->add(['weather' => '=1+1', 'collection_method' => '-5 cm', 'details' => ['well_type' => 'tube_well'], 'readings' => [['parameter' => 'redox', 'value' => -120, 'unit' => 'mV']], 'team' => [$this->manager->id], 'notes' => 'Private']);
        $this->add(['sample_type' => 'soil', 'depth_top' => 0, 'depth_unit' => 'cm']);
        $csv = $this->get(self::API.'/samples/export?sample_type=groundwater', ['X-Organization-Id' => $this->org->id])->assertOk()->streamedContent();
        $lines = array_map(fn (string $l) => str_getcsv($l), array_filter(explode("\n", trim($csv))));
        $this->assertCount(2, $lines);
        $row = array_combine(array_map(fn ($c) => trim($c, "\xEF\xBB\xBF\" \r"), $lines[0]), $lines[1]);
        $this->assertSame(["'=1+1", "'-5 cm", '-120', 'tube_well', '2026-06-14 03:30', $this->manager->name, 'Private', '500'], [$row['weather'], $row['collection_method'], $row['redox_mv'], $row['well_type'], $row['collected_at_utc'], $row['team'], $row['notes'], $row['container_amount']]);
        $viewer = $this->by($this->viewer)->get(self::API.'/samples/export', ['X-Organization-Id' => $this->org->id])->assertOk();
        $this->assertStringNotContainsString('Private', $viewer->streamedContent());
    }

    public function test_lists_only_have_what_the_person_sees(): void
    {
        $mine = $this->add();
        $hidden = Project::factory()->create();
        $site = $this->site(['project_id' => $hidden->id]);
        $theirs = $this->sample(['project_id' => $hidden->id, 'sampling_site_id' => $site->id]);
        foreach (['/samples', "/samples?project_id={$hidden->id}", '/samples?search='.$theirs->sample_code] as $path) {
            $this->assertNotContains($theirs->id, array_column($this->ask('GET', $path)->assertOk()->json('data'), 'id'));
        }
        $this->ask('GET', '/samples/summary')->assertJsonPath('data.total', 1);
        foreach (["/samples/{$theirs->id}", "/samples/{$theirs->id}/history", "/samples/{$theirs->id}/photos", "/projects/{$hidden->id}/samples", "/projects/{$hidden->id}/samples/summary"] as $path) {
            $this->ask('GET', $path)->assertNotFound();
        }
        $this->ask('POST', '/samples/bulk', ['action' => 'store', 'ids' => [$theirs->id, $mine['id']]])->assertJsonPath('data.0.ok', false)->assertJsonPath('data.0.sample_code', null)->assertJsonPath('data.1.ok', true);
        // A site, visit, original or person of another project cannot be used.
        foreach (['sampling_site_id' => $site->id, 'collected_by' => $this->newcomer()->id] as $field => $id) {
            $this->by($this->manager)->ask('POST', "{$this->path}/samples", $this->record([$field => $id]))->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }
    }
}
