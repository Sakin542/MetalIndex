<?php

namespace Tests\Feature\Metals;

use App\Models\PreservationRule;
use App\Services\Research\Concentrations;

/** A form and its total never share a limit, a holding time or a result, and are never added up. */
class MetalFormsTest extends MetalTestCase
{
    public function test_chromium_vi_and_total_chromium_have_their_own_limits_rules_and_results(): void
    {
        [$total, $six] = [$this->id('Cr'), $this->id('CrVI')];
        PreservationRule::factory()->create(['heavy_metal_id' => $total, 'holding_hours' => 4320]);
        PreservationRule::factory()->create(['heavy_metal_id' => null, 'holding_hours' => 100]);
        $this->results($this->sample(), ['Cr' => 0.03]);
        $usage = fn (int $id) => $this->ask('GET', self::METALS."/{$id}/usage")->assertOk()->json('data');

        $this->assertSame([1, 2], [$usage($total)['counts']['results'], count($usage($total)['rules'])]);
        $this->assertSame([0, []], [$usage($six)['counts']['results'], $usage($six)['rules']]);
        $limits = fn (int $id) => array_column($usage($id)['limits'], 'id');
        $this->assertNotEmpty($limits($total));
        $this->assertNotEmpty($limits($six));
        $this->assertSame([], array_intersect($limits($total), $limits($six)));
    }

    public function test_a_new_form_starts_without_rules_and_without_micromoles(): void
    {
        $arsenic = $this->id('As');
        PreservationRule::factory()->create(['heavy_metal_id' => $arsenic]);
        PreservationRule::factory()->create(['heavy_metal_id' => null]);
        $form = $this->ask('POST', self::METALS, self::form($arsenic))->assertCreated()->json('data');
        $this->assertSame([true, 'As', null], [$form['is_form'], $form['parent']['symbol'], $form['atomic_mass']]);
        $this->assertNotContains('umol/L', $form['display_units']['groundwater']['offered']);
        $this->ask('GET', self::METALS."/{$form['id']}/usage")->assertJsonPath('data.rules', [])->assertJsonPath('data.limits', []);
        $this->ask('GET', self::METALS."/{$form['id']}/convert?value=1&from=mg/L&to=umol/L")->assertUnprocessable()->assertJsonPath('code', 'unit_molar_mass_missing');
        $this->project->update(['environments' => ['groundwater']]);
        $warnings = collect($this->targets([$arsenic, $form['id']])->assertOk()->json('data.metals'))->mapWithKeys(fn (array $m) => [$m['symbol'] => array_column($m['warnings'], 'kind')]);
        $this->assertSame(['holding', 'limit'], $warnings['AsIII']);
        $this->assertSame([], $warnings['As']);
    }

    public function test_an_index_counts_the_total_and_not_its_form_again(): void
    {
        $this->results($this->sample(), ['Cr' => 0.05, 'CrVI' => 0.02, 'Pb' => 0.01]);
        $rows = app(Concentrations::class)->approved($this->manager, 'water', $this->project->id);
        $this->assertNotEmpty($rows);
        $codes = $rows->pluck('total', 'metal');
        $this->assertSame('Cr', $codes['CrVI'] ?? null);
        $this->assertNull($codes['Cr']);
    }
}
