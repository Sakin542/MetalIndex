<?php

namespace Tests\Feature\Samples;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Jobs\BroadcastSampleChanges;
use App\Models\HeavyMetal;
use App\Models\Sample;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** Total chromium and chromium VI are two entries; a rule for all metals never speaks for chromium VI. */
class ChromiumTest extends SampleTestCase
{
    private const NAME = 'Chromium VI (hexavalent)';

    private function metal(string $symbol): int
    {
        return HeavyMetal::query()->where('symbol', $symbol)->value('id');
    }

    private function targets(string ...$symbols): void
    {
        $this->project->update(['target_metals' => array_map($this->metal(...), $symbols)]);
    }

    /** @return list<int> */
    private function found(string $holding): array
    {
        return array_column($this->ask('GET', "/samples?holding={$holding}")->assertOk()->json('data'), 'id');
    }

    public function test_the_migration_renames_and_adds_but_touches_no_record(): void
    {
        $sample = $this->add();
        $chromium = $this->metal('Cr');
        // As before the split.
        DB::table('standard_limits')->where('heavy_metal_id', $this->metal('CrVI'))->update(['heavy_metal_id' => $chromium]);
        $limits = DB::table('standard_limits')->orderBy('id')->get(['id', 'heavy_metal_id', 'limit_value'])->all();
        foreach (['metal_values', 'metal_versions'] as $table) {
            DB::table($table)->where('heavy_metal_id', $this->metal('CrVI'))->delete();
        }
        DB::table('heavy_metals')->where('symbol', 'CrVI')->delete();
        DB::table('heavy_metals')->where('id', $chromium)->update(['name' => 'Chromium']);
        $migration = require database_path('migrations/2026_12_31_000003_separate_chromium_vi.php');

        $migration->up();
        $migration->up();
        $this->assertSame([[$chromium, 'Chromium (total)']], HeavyMetal::query()->where('symbol', 'Cr')->get()->map(fn ($m) => [$m->id, $m->name])->all());
        $this->assertSame([self::NAME], HeavyMetal::query()->where('symbol', 'CrVI')->pluck('name')->all());
        $this->assertEquals($limits, DB::table('standard_limits')->orderBy('id')->get(['id', 'heavy_metal_id', 'limit_value'])->all());
        $this->assertDatabaseHas('samples', ['id' => $sample['id'], 'version' => 1]);

        // A name somebody chose stays.
        DB::table('heavy_metals')->where('id', $chromium)->update(['name' => 'Chrome']);
        $migration->up();
        $this->assertSame('Chrome', HeavyMetal::query()->whereKey($chromium)->value('name'));
    }

    public function test_the_japanese_limit_moves_to_chromium_vi_and_no_other_limit_changes(): void
    {
        [$total, $six] = [$this->metal('Cr'), $this->metal('CrVI')];
        $rows = fn () => DB::table('standard_limits')->orderBy('id')->get()->keyBy('id')->map(fn ($row) => (array) $row)->all();
        $seeded = array_filter($rows(), fn (array $row) => $row['heavy_metal_id'] === $six);
        $this->assertSame([['Chromium(VI) only', 'mg/L', 0.02]], array_map(fn (array $r) => [$r['notes'], $r['unit'], (float) $r['limit_value']], array_values($seeded)));
        $id = array_key_first($seeded);
        DB::table('standard_limits')->where('id', $id)->update(['heavy_metal_id' => $total]);
        $before = $rows();
        $migration = require database_path('migrations/2026_12_31_000004_move_japanese_limit_to_chromium_vi.php');

        $migration->up();
        $after = $rows();
        $this->assertSame($six, $after[$id]['heavy_metal_id']);
        $this->assertEquals($before, array_replace($after, [$id => [...$after[$id], 'heavy_metal_id' => $total, 'updated_at' => $before[$id]['updated_at']]]));
        $migration->up();
        $this->assertEquals($after, $rows());
        $migration->down();
        $this->assertSame($total, $rows()[$id]['heavy_metal_id']);
    }

    public function test_a_rule_for_all_metals_or_for_total_chromium_never_covers_chromium_vi(): void
    {
        $this->rule(['holding_hours' => 4320]);
        $this->rule(['holding_hours' => 4000, 'heavy_metal_id' => $this->metal('Cr')]);
        $this->targets('CrVI');
        $sample = $this->add();
        $this->assertSame([null, [], [self::NAME]], [$sample['holding_ends_at'], $sample['holding'], $sample['holding_not_set']]);
        $this->assertSame([[], [$sample['id']]], [$this->found('ok'), $this->found('none')]);
    }

    public function test_with_other_metals_the_sample_is_not_shown_as_fine(): void
    {
        $this->rule(['holding_hours' => 4320]);
        $this->targets('Cr', 'CrVI');
        $sample = $this->add();
        $this->assertSame([[4320], [self::NAME]], [array_column($sample['holding'], 'hours'), $sample['holding_not_set']]);
        $this->assertSame([[], [$sample['id']]], [$this->found('ok'), $this->found('none')]);
        $this->assertSame([[self::NAME]], array_column($this->ask('GET', '/samples')->json('data'), 'holding_not_set'));
        $this->assertStringContainsString(self::NAME, $this->ask('GET', '/samples/export')->assertOk()->streamedContent());
        $form = $this->ask('GET', "{$this->path}/samples/options")->json('data.holding_not_set');
        $this->assertSame([self::NAME], $form['groundwater']);
        // The time of the other metals still warns.
        $this->travelTo('2026-12-30 12:00:00');
        $this->assertSame([[$sample['id']], []], [$this->found('over'), $this->found('none')]);
    }

    public function test_the_limit_of_the_laboratory_counts_for_its_sample_type_only(): void
    {
        $this->rule(['holding_hours' => 4320]);
        $this->targets('Pb', 'CrVI');
        $this->rule(['holding_hours' => 100, 'heavy_metal_id' => $this->metal('CrVI')]);
        $sample = $this->add();
        $this->assertSame([[], ['CrVI', null], '2026-06-18T07:30:00+00:00'], [$sample['holding_not_set'], array_column($sample['holding'], 'metal'), $sample['holding_ends_at']]);
        $this->assertSame([$sample['id']], $this->found('ok'));
        $soil = $this->add(['sample_type' => 'soil', 'containers' => [['type' => 'hdpe_bottle', 'amount' => 500, 'unit' => 'g']], 'depth_top' => 0, 'depth_bottom' => 10, 'depth_unit' => 'cm', 'depth_reference' => 'ground']);
        $this->assertSame([self::NAME], $soil['holding_not_set']);
    }

    public function test_a_rule_without_a_holding_time_does_not_set_one(): void
    {
        $this->targets('CrVI');
        $this->rule(['holding_hours' => null, 'heavy_metal_id' => $this->metal('CrVI')]);
        $this->assertSame([self::NAME], $this->add()['holding_not_set']);
    }

    public function test_nothing_is_said_where_no_holding_time_runs_or_chromium_vi_is_not_measured(): void
    {
        $this->rule();
        $this->targets('Cr');
        $this->assertSame([], $this->add()['holding_not_set']);
        $this->targets('CrVI');
        $this->assertSame([], $this->add(['qc_kind' => 'trip_blank'])['holding_not_set']);
        $this->assertSame([], $this->add(['status' => 'planned'])['holding_not_set']);
    }

    public function test_open_pages_hear_when_the_limit_is_entered(): void
    {
        $this->rule(['holding_hours' => 24]);
        $this->targets('Pb', 'CrVI');
        $this->add();
        $admin = $this->user(UserRole::Researcher);
        $this->member(OrganizationRole::Admin, user: $admin);
        Queue::fake([BroadcastSampleChanges::class]);
        // Longer than the other rule, so the end itself does not move.
        $this->by($admin)->ask('POST', '/preservation-rules', ['sample_type' => 'groundwater', 'heavy_metal_id' => $this->metal('CrVI'), 'holding_hours' => 48, 'source' => 'Method A'])->assertCreated();
        Queue::assertPushed(BroadcastSampleChanges::class, 1);
        $this->assertSame(1, Sample::query()->count());
    }

    public function test_the_entry_cannot_be_deleted_or_turned_into_another_metal(): void
    {
        $id = $this->metal('CrVI');
        $this->by($this->user(UserRole::Admin));
        $this->ask('DELETE', "/metals/{$id}")->assertConflict();
        $now = $this->ask('GET', "/metals/{$id}")->assertOk()->json('data');
        $same = [
            ...array_intersect_key($now, array_flip(['symbol', 'name', 'name_bn', 'type', 'chemical_group', 'default_units', 'version'])), 'parent_id' => $now['parent']['id'], 'reason' => 'Measured on its own',
            'values' => array_map(fn (array $v) => array_intersect_key($v, array_flip(['field', 'subject', 'value', 'note', 'source_name', 'source_url', 'source_version'])), $now['values']),
        ];
        $this->ask('PUT', "/metals/{$id}", [...$same, 'symbol' => 'CrX'])->assertConflict()->assertJsonPath('code', 'metal_locked');
        $this->ask('PUT', "/metals/{$id}", [...$same, 'parent_id' => $this->metal('Pb')])->assertConflict()->assertJsonPath('code', 'metal_locked');
        $this->ask('PUT', "/metals/{$id}", [...$same, 'name_bn' => 'ক্রোমিয়াম VI'])->assertOk()->assertJsonPath('data.symbol', 'CrVI')->assertJsonPath('data.version', $now['version'] + 1);
    }
}
