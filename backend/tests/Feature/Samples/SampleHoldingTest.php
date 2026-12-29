<?php

namespace Tests\Feature\Samples;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\HeavyMetal;
use App\Models\PreservationRule;
use App\Models\Sample;

/** Holding times and preservation rules. The numbers of the rules are made up. */
class SampleHoldingTest extends SampleTestCase
{
    private function cards(): array
    {
        $data = $this->ask('GET', '/samples/summary')->assertOk()->json('data');

        return [$data['holding_soon'], $data['holding_over']];
    }

    private function found(string $holding): int
    {
        return $this->ask('GET', "/samples?holding={$holding}")->assertOk()->json('meta.total');
    }

    public function test_the_time_counts_from_the_collection(): void
    {
        $this->rule(['holding_hours' => 100, 'source' => 'Method A', 'version' => 3]);
        $sample = $this->add(); // 14 June 03:30 UTC
        $this->assertSame('2026-06-18T07:30:00+00:00', $sample['holding_ends_at']);
        $this->assertSame([['Method A', 3, 100]], array_map(fn (array $h) => [$h['source'], $h['rule_version'], $h['hours']], $sample['holding']));
        $this->assertSame([[0, 0], 1, 0, 0], [$this->cards(), $this->found('ok'), $this->found('soon'), $this->found('over')]);
        $this->travelTo('2026-06-17 12:00:00');
        $this->assertSame([[1, 0], 0, 1, 0], [$this->cards(), $this->found('ok'), $this->found('soon'), $this->found('over')]);
        $this->travelTo('2026-06-20 12:00:00');
        $this->assertSame([[0, 1], 0, 0, 1], [$this->cards(), $this->found('ok'), $this->found('soon'), $this->found('over')]);
    }

    public function test_without_a_rule_nothing_is_invented(): void
    {
        $this->assertSame(0, PreservationRule::query()->count());
        $this->rule(['sample_type' => 'soil']);
        $sample = $this->add();
        $this->assertSame([null, []], [$sample['holding_ends_at'], $sample['holding']]);
        $this->assertSame([[0, 0], 1], [$this->cards(), $this->found('none')]);
    }

    public function test_the_metals_of_the_project_decide_and_the_shortest_time_counts(): void
    {
        [$as, $hg] = array_map(fn (string $s) => HeavyMetal::query()->where('symbol', $s)->value('id'), ['As', 'Hg']);
        $this->rule(['heavy_metal_id' => $as, 'holding_hours' => 500]);
        $this->rule(['heavy_metal_id' => $hg, 'holding_hours' => 50]);
        $this->project->update(['target_metals' => [$as]]);
        $this->assertSame(['As'], array_column($this->add()['holding'], 'metal'));
        // More metals: the samples that wait already get the shorter time.
        $id = Sample::query()->value('id');
        $this->project->update(['target_metals' => [$as, $hg]]);
        $both = $this->ask('GET', "/samples/{$id}")->json('data');
        $this->assertSame([['Hg', 'As'], '2026-06-16T05:30:00+00:00'], [array_column($both['holding'], 'metal'), $both['holding_ends_at']]);
    }

    public function test_an_unknown_time_counts_from_the_start_of_the_day(): void
    {
        $this->rule(['holding_hours' => 24]);
        $this->assertSame('2026-06-14T18:00:00+00:00', $this->add(['collection_time' => null, 'time_unknown_reason' => 'x'])['holding_ends_at']);
    }

    public function test_it_ends_with_the_analysis_or_a_loss_and_not_for_blanks_and_plans(): void
    {
        $this->rule();
        $this->move($sample = $this->add(), 'lost', 'x')->assertOk()->assertJsonPath('data.holding_ends_at', null);
        $this->move($sample, 'collected', 'Found again')->assertOk()->assertJsonPath('data.holding_ends_at', '2026-06-18T07:30:00+00:00');
        $this->assertNull($this->add(['qc_kind' => 'trip_blank'])['holding_ends_at']);
        $this->assertNull($this->add(['status' => 'planned'])['holding_ends_at']);
    }

    public function test_another_container_or_preservation_needs_a_reason(): void
    {
        $this->rule(['containers' => ['hdpe_bottle'], 'preservation_method' => 'acidified', 'max_ph' => 3]);
        $bottle = fn (array $values) => $this->ask('POST', "{$this->path}/samples", $this->record(['is_filtered' => true, 'containers' => [$values]]));
        $bottle(['type' => 'hdpe_bottle', 'preservation_method' => 'acidified', 'preservation_ph' => 2])->assertCreated()->assertJsonPath('data.warnings', []);
        $bottle(['type' => 'glass_bottle', 'preservation_method' => 'acidified'])->assertUnprocessable()->assertJsonValidationErrorFor('containers.0.exception_reason');
        $bottle(['type' => 'hdpe_bottle', 'preservation_method' => 'acidified', 'preservation_ph' => 5])->assertUnprocessable();
        $kept = $bottle(['type' => 'hdpe_bottle', 'preservation_method' => 'cooled', 'exception_reason' => 'No acid in the field'])->assertCreated()->json('data');
        $this->assertSame(['containers.0.exception_reason'], array_column($kept['warnings'], 'field'));
    }

    public function test_the_organization_keeps_its_rules_with_source_and_version(): void
    {
        $sample = $this->add();
        $rule = ['sample_type' => 'groundwater', 'holding_hours' => 24, 'source' => 'Method A'];
        $this->by($this->manager)->ask('POST', '/preservation-rules', $rule)->assertForbidden();
        $admin = $this->user(UserRole::Researcher);
        $this->member(OrganizationRole::Admin, user: $admin);
        $this->by($admin)->ask('POST', '/preservation-rules', [...$rule, 'source' => ''])->assertUnprocessable()->assertJsonValidationErrorFor('source');
        $id = $this->ask('POST', '/preservation-rules', $rule)->assertCreated()->assertJsonPath('data.version', 1)->json('data.id');
        // A sample that waits gets its time, and stays the same version.
        $row = Sample::query()->findOrFail($sample['id']);
        $this->assertSame(['2026-06-15T03:30:00+00:00', 1], [$row->holding_ends_at->toIso8601String(), $row->version]);
        $second = $this->ask('PUT', "/preservation-rules/{$id}", [...$rule, 'holding_hours' => 48])->assertOk()->assertJsonPath('data.version', 2)->json('data.id');
        $this->assertSame([[1, false], [2, true]], PreservationRule::query()->orderBy('version')->get()->map(fn ($r) => [$r->version, $r->is_active])->all());
        $this->by($this->viewer)->ask('GET', '/preservation-rules')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.can_manage', false);
        $this->by($admin)->ask('DELETE', "/preservation-rules/{$second}")->assertOk();
        $this->assertNull($row->refresh()->holding_ends_at);
        $this->assertSame(2, PreservationRule::query()->count());
    }
}
