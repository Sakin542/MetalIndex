<?php

namespace Tests\Feature\Metals;

use App\Models\HeavyMetal;
use App\Models\PreservationRule;
use App\Models\Sample;
use Illuminate\Support\Facades\DB;

/** Favourites, order, units, saved groups, target metals, the list and its export. */
class MetalSettingsTest extends MetalTestCase
{
    public function test_favourites_order_and_units_are_only_for_the_organization(): void
    {
        [$lead, $zinc] = [$this->id('Pb'), $this->id('Zn')];
        $before = DB::table('heavy_metals')->orderBy('id')->get()->all();
        $save = fn (array $values, int $version) => $this->ask('PUT', self::METALS."/{$lead}/settings", [...$values, 'version' => $version]);
        $save(['is_favourite' => true], 0)->assertForbidden(); // a project manager
        $this->by($this->admin);
        $save(['is_favourite' => true, 'display_units' => ['groundwater' => 'ug/L', 'soil' => null]], 0)->assertOk()->assertJsonPath('data.settings.is_favourite', true)->assertJsonPath('data.display_units.groundwater.unit', 'ug/L')->assertJsonPath('data.display_units.soil.from', 'metal');
        $save(['is_favourite' => false], 0)->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $save(['display_units' => ['groundwater' => 'mg/kg']], 1)->assertUnprocessable();
        $save(['display_units' => ['soil' => 'umol/L']], 1)->assertUnprocessable();
        $this->ask('PUT', self::METALS.'/order', ['ids' => [$zinc, $lead], 'before' => []])->assertOk();
        // Somebody who still saw the old order does not overwrite this one without a word.
        $this->ask('PUT', self::METALS.'/order', ['ids' => [$lead], 'before' => []])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->assertSame(['Zn', 'Pb', 'Cr'], array_slice(array_column($this->ask('GET', self::METALS)->json('data'), 'symbol'), 0, 3));
        $this->assertSame(['Pb'], array_column($this->ask('GET', self::METALS.'?favourite=1')->json('data'), 'symbol'));
        $this->assertEquals($before, DB::table('heavy_metals')->orderBy('id')->get()->all());

        $other = $this->member(\App\Enums\OrganizationRole::Owner, \App\Models\Organization::factory()->create());
        $this->by($other->user)->ask('GET', self::METALS."/{$lead}", [], $other->organization_id)->assertOk()->assertJsonPath('data.settings.is_favourite', false)->assertJsonPath('data.display_units.groundwater.unit', 'mg/L');
    }

    public function test_results_are_shown_in_the_unit_of_the_organization_and_stored_as_reported(): void
    {
        $this->results($sample = $this->sample(), ['Pb' => 0.0123]);
        $this->assertNull($this->ask('GET', '/measurements')->json('data.0.shown_as'));
        $this->by($this->admin)->ask('PUT', self::METALS."/{$this->id('Pb')}/settings", ['version' => 0, 'display_units' => ['surface_water' => 'ug/L']])->assertOk();
        $row = $this->ask('GET', '/measurements')->json('data.0');
        $this->assertSame([['value' => '12.3', 'unit' => 'ug/L', 'below_limit' => false], 'mg/L'], [$row['shown_as'], $row['unit']]);
        $this->assertSame([0.0123, 'mg/L'], [(float) DB::table('measurements')->where('sample_id', $sample->id)->value('measured_value'), DB::table('measurements')->value('unit')]);
    }

    public function test_saved_groups(): void
    {
        $ids = [$this->id('Pb'), $this->id('As')];
        $this->by($this->researcher)->ask('POST', '/metal-groups', ['name' => 'Wells', 'metal_ids' => $ids])->assertForbidden();
        $group = $this->by($this->manager)->ask('POST', '/metal-groups', ['name' => 'Wells', 'metal_ids' => $ids])->assertCreated()->json('data');
        $this->assertSame([$ids, $this->manager->name], [$group['metal_ids'], $group['created_by']['name']]);
        $this->ask('POST', '/metal-groups', ['name' => 'Wells', 'metal_ids' => $ids])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->ask('PUT', "/metal-groups/{$group['id']}", ['name' => 'Wells', 'metal_ids' => [$ids[1]], 'version' => 1])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.metal_ids', [$ids[1]]);
        $this->ask('PUT', "/metal-groups/{$group['id']}", ['name' => 'Wells', 'metal_ids' => $ids, 'version' => 1])->assertConflict();
        $this->by($this->newcomer())->ask('DELETE', "/metal-groups/{$group['id']}")->assertForbidden();
        $this->by($this->manager)->ask('DELETE', "/metal-groups/{$group['id']}")->assertOk();
        $this->ask('GET', '/metal-groups')->assertOk()->assertJsonPath('data', []);
    }

    public function test_taking_a_target_metal_off_shows_what_is_there_and_deletes_nothing(): void
    {
        [$lead, $zinc] = [$this->id('Pb'), $this->id('Zn')];
        $this->targets([$lead, $zinc])->assertOk();
        $this->results($this->sample(), ['Pb' => 0.01]);
        $this->targets([$zinc])->assertConflict()->assertJsonPath('code', 'target_metals_in_use')->assertJsonPath('data.metals.0.symbol', 'Pb')->assertJsonPath('data.metals.0.uses.results', 1);
        // The form of the project asks the same.
        $this->ask('PUT', $this->path, ['target_metals' => [$zinc], 'version' => $this->version()])->assertConflict()->assertJsonPath('code', 'target_metals_in_use');
        $this->assertSame([$lead, $zinc], $this->project->refresh()->target_metals);
        $this->targets([$zinc], ['confirm_removal' => true])->assertOk();
        $this->assertSame([1, 1], [Sample::query()->count(), DB::table('measurements')->where('heavy_metal_id', $lead)->count()]);
        $this->targets([$zinc], ['version' => 1])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->by($this->viewer)->targets([])->assertForbidden();
    }

    public function test_warnings_say_what_is_not_set_for_the_samples_of_the_project(): void
    {
        $this->project->update(['environments' => ['groundwater', 'soil']]);
        PreservationRule::factory()->create(['sample_type' => 'groundwater', 'holding_hours' => 4320]);
        $metals = collect($this->targets([$this->id('Pb'), $this->id('CrVI')])->assertOk()->json('data.metals'))->keyBy('symbol');
        $of = fn (string $symbol) => collect($metals[$symbol]['warnings'])->mapWithKeys(fn (array $w) => [$w['kind'] => $w['sample_types']])->all();
        $this->assertSame(['soil'], $of('Pb')['holding']);
        $this->assertSame(['groundwater', 'soil'], $of('CrVI')['holding']);
    }

    public function test_the_list_finds_and_filters(): void
    {
        $own = $this->own();
        $this->results($this->sample(), ['Sb' => 1]);
        $symbols = fn (string $query) => array_column($this->ask('GET', self::METALS."?{$query}")->assertOk()->json('data'), 'symbol');
        foreach (['search=antim', 'search=7440-36', 'search='.urlencode('অ্যান্টি'), 'list=custom', 'verified=0', 'in_use=1', 'type=metalloid&list=custom'] as $query) {
            $this->assertSame(['Sb'], $symbols($query), $query);
        }
        $this->assertNotContains('Sb', $symbols('in_use=0&per_page=100'));
        $this->assertContains('Cu', $symbols('missing=iarc_group&per_page=100'));
        $this->assertNotContains('CrVI', $symbols('missing=atomic_number&per_page=100'));
        $this->by($this->admin)->act('archive', $own)->assertOk();
        $this->assertSame(['Sb'], $symbols('state=archived'));
        $this->assertSame([], $symbols('search=%25'));
    }

    public function test_up_to_four_metals_are_compared_in_the_order_asked(): void
    {
        $ids = array_map($this->id(...), ['Zn', 'Pb', 'CrVI', 'As']);
        $query = fn (array $ids) => self::METALS.'/compare?'.http_build_query(['ids' => $ids]);
        $data = $this->ask('GET', $query($ids))->assertOk()->json('data');
        $this->assertSame(['Zn', 'Pb', 'CrVI', 'As'], array_column($data, 'symbol'));
        $this->assertNotEmpty($data[1]['limits']);
        $this->ask('GET', $query([...$ids, $this->id('Cu')]))->assertUnprocessable();
        $this->ask('GET', $query([99999]))->assertNotFound();
    }

    public function test_the_csv_has_every_source_and_no_formula(): void
    {
        $this->own(['values' => [self::value('atomic_weight', '121.76', ['source_name' => '=HYPERLINK("http://x")', 'note' => '@SUM(1)'])]]);
        $csv = $this->ask('GET', self::METALS.'/export?list=custom')->assertOk()->streamedContent();
        $rows = array_map(fn (string $line) => str_getcsv($line, escape: ''), array_filter(explode("\n", trim($csv))));
        $row = array_combine(array_map(fn (string $h) => ltrim($h, "\xEF\xBB\xBF"), $rows[0]), $rows[1]);
        $this->assertSame([2, 'Sb', 'Custom', 'Not verified', '121.76', 'https://example.test/antimony', '2024', 'Not set'], [count($rows), $row['symbol'], $row['list'], $row['verified'], $row['atomic_weight'], $row['atomic_weight_source_link'], $row['atomic_weight_source_version'], $row['role']]);
        $this->assertStringStartsNotWith('=', $row['atomic_weight_source']);
        $this->assertStringStartsNotWith('@', $row['atomic_weight_note']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'metals_exported']);
    }

    public function test_the_list_asks_the_same_number_of_questions_for_any_number_of_metals(): void
    {
        $count = function () {
            $this->app->forgetScopedInstances();
            $this->useOrganization($this->org);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->ask('GET', self::METALS.'?per_page=100')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->own();
        $count(); // what is only asked once
        $add = fn (string $symbol, string $name, int $number) => $this->own(['symbol' => $symbol, 'name' => $name, 'atomic_number' => $number, 'values' => []]);
        $add('Se', 'Selenium', 34);
        $few = $count();
        foreach ([['V', 'Vanadium', 23], ['U', 'Uranium', 92], ['Tl', 'Thallium', 81]] as [$symbol, $name, $number]) {
            $add($symbol, $name, $number);
        }
        $this->assertSame($few, $count());
        $this->assertSame(18, HeavyMetal::query()->count());
    }
}
