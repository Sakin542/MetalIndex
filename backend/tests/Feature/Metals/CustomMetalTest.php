<?php

namespace Tests\Feature\Metals;

use App\Models\HeavyMetal;
use App\Models\MetalVersion;
use Illuminate\Support\Facades\DB;

/** Metals of an organization: what is checked, who confirms, and what can no longer change. */
class CustomMetalTest extends MetalTestCase
{
    public function test_a_metal_is_added_with_its_sources_and_waits_for_a_second_person(): void
    {
        $metal = $this->own(['symbol' => 'SB']);
        $this->assertSame(['Sb', 51, '7440-36-0', '121.7600', 'active', false, false, 1], [$metal['symbol'], $metal['atomic_number'], $metal['cas_number'], $metal['atomic_mass'], $metal['state'], $metal['is_standard'], $metal['verified'], $metal['version']]);
        $weight = collect($metal['values'])->firstWhere('field', 'atomic_weight');
        $this->assertSame(['121.76', 'g/mol', 'Test source', '2024', now()->toDateString(), $this->manager->name], [$weight['value'], $weight['unit'], $weight['source_name'], $weight['source_version'], $weight['checked_on'], $weight['checked_by']]);
        $this->assertContains('iarc_group', $metal['missing']);

        $this->act('verify', $metal)->assertForbidden();
        $this->by($this->admin)->act('verify', $metal)->assertOk()->assertJsonPath('data.verified.by', $this->admin->name);
        // A change has to be confirmed again, and not by the one who made it.
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 2, 'name_bn' => 'x']))->assertOk()->assertJsonPath('data.verified', false);
        $this->act('verify', $metal)->assertForbidden();
        $this->by($this->owner->user)->act('verify', $metal)->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'metal_verified', 'subject_id' => $metal['id']]);
    }

    public function test_saving_without_a_change_keeps_the_confirmation(): void
    {
        $metal = $this->own();
        $this->by($this->admin)->act('verify', $metal)->assertOk();
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 2]))->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.verified.by', $this->admin->name);
        $this->assertSame(2, MetalVersion::query()->where('heavy_metal_id', $metal['id'])->count());
    }

    public function test_what_is_not_real_is_refused(): void
    {
        $arsenic = $this->id('As');
        foreach ([
            'symbol' => ['symbol' => 'Xx'], 'atomic_number' => ['atomic_number' => 50], 'name' => ['name' => 'Selenium'], 'type' => ['type' => 'gas'], 'reason' => ['reason' => ''], 'default_units' => ['default_units' => []],
            'values.0.value' => ['values' => [self::value('cas_number', '7440-36-1')]], 'values.1.value' => ['values' => [self::value('atomic_weight', '1'), self::value('atomic_weight', '2')]],
            'values.0.subject' => ['values' => [self::value('role', 'essential', ['subject' => 'x'])]], 'values.0.source_name' => ['values' => [['field' => 'role', 'value' => 'essential', 'source_url' => 'https://example.test']]],
            'values.0.source_url' => ['values' => [self::value('role', 'essential', ['source_url' => 'javascript:alert(1)'])]], 'values.0.field' => ['values' => [self::value('colour', 'grey')]],
            'default_units.soil.unit' => ['default_units' => ['soil' => ['unit' => 'mg/L', 'basis' => 'dry']]], 'default_units.soil.basis' => ['default_units' => ['soil' => ['unit' => 'mg/kg']]], 'default_units.groundwater.basis' => ['default_units' => ['groundwater' => ['unit' => 'mg/L', 'basis' => 'dry']]],
        ] as $field => $wrong) {
            $this->ask('POST', self::METALS, self::antimony($wrong))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        // An IARC group without the form it is about; an element as a form; a form of a form.
        $this->ask('POST', self::METALS, self::antimony(['values' => [self::value('iarc_group', '1')]]))->assertJsonValidationErrors('values.0.value');
        $this->ask('POST', self::METALS, self::form($arsenic, ['symbol' => 'Sb']))->assertJsonValidationErrors('symbol');
        $this->ask('POST', self::METALS, self::form($this->id('CrVI')))->assertJsonValidationErrors('parent_id');
        $this->ask('POST', self::METALS, [...self::form($arsenic), 'atomic_number' => 33])->assertJsonValidationErrors('atomic_number');
        $this->assertSame(13, HeavyMetal::query()->count());
    }

    public function test_the_same_metal_is_found_by_symbol_number_cas_and_name(): void
    {
        $lead = $this->id('Pb');
        $this->ask('POST', self::METALS, self::antimony(['symbol' => 'Pb', 'name' => 'Plumbum', 'atomic_number' => 82, 'values' => []]))->assertConflict()
            ->assertJsonPath('code', 'metal_exists')->assertJsonPath('data.matches.0.id', $lead)->assertJsonPath('data.matches.0.is_standard', true)->assertJsonPath('data.matches.0.same', ['symbol', 'atomic number']);
        $this->ask('POST', self::METALS, self::antimony(['values' => [self::value('cas_number', '7439-92-1')]]))->assertConflict()->assertJsonPath('data.matches.0.same', ['CAS number']);
        $six = self::form($this->id('Cr'), ['symbol' => 'Cr6', 'name' => 'Chromium VI hexavalent']);
        $this->ask('POST', self::METALS, $six)->assertConflict()->assertJsonPath('code', 'metal_similar')->assertJsonPath('data.matches.0.symbol', 'CrVI');
        $this->own();
        $this->ask('POST', self::METALS, self::antimony())->assertConflict()->assertJsonPath('code', 'metal_exists')->assertJsonPath('data.matches.0.is_standard', false);
    }

    /** Somebody else saves the same metal between the check and the insert: the unique key stops the second one. */
    public function test_two_people_at_the_same_moment_make_one_metal(): void
    {
        $done = false;
        HeavyMetal::creating(function (HeavyMetal $m) use (&$done) {
            if (! $done) {
                $done = true;
                DB::table('heavy_metals')->insert(['organization_id' => $this->org->id, 'symbol' => 'Sb', 'name' => 'Antimony', 'atomic_number' => 51, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->ask('POST', self::METALS, self::antimony())->assertConflict()->assertJsonPath('code', 'metal_exists');
        $this->assertLessThanOrEqual(1, HeavyMetal::query()->where('symbol', 'Sb')->count());
    }

    public function test_a_draft_cannot_be_chosen_until_it_is_accepted(): void
    {
        $this->by($this->researcher)->ask('POST', self::METALS, self::antimony())->assertForbidden();
        $draft = $this->ask('POST', self::METALS, self::antimony(['state' => 'draft']))->assertCreated()->json('data');
        $this->ask('PUT', self::METALS."/{$draft['id']}", self::antimony(['version' => 1, 'name_bn' => null]))->assertOk();
        $this->act('accept', $draft)->assertForbidden();
        $this->by($this->manager)->targets([$draft['id']])->assertUnprocessable();
        $this->assertNotContains($draft['id'], array_column($this->ask('GET', self::METALS.'/options')->json('data.metals'), 'id'));
        $this->act('accept', $draft)->assertOk()->assertJsonPath('data.state', 'active');
        $this->targets([$draft['id']])->assertOk();
        // Accepted: no longer the draft of the researcher.
        $this->by($this->researcher)->ask('PUT', self::METALS."/{$draft['id']}", self::antimony(['version' => 3]))->assertForbidden();
    }

    public function test_a_metal_in_use_is_locked_and_can_only_be_archived(): void
    {
        $metal = $this->own();
        $sample = $this->sample();
        $this->results($sample, ['Sb' => 0.004]);
        $this->ask('GET', self::METALS."/{$metal['id']}")->assertJsonPath('data.locked', true)->assertJsonPath('data.counts.results', 1)->assertJsonPath('data.counts.samples', 1);

        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'symbol' => 'Se', 'name' => 'Selenium', 'atomic_number' => 34, 'values' => []]))->assertConflict()->assertJsonPath('code', 'metal_locked')->assertJsonPath('data.uses', ['results']);
        $this->ask('PUT', self::METALS."/{$metal['id']}", [...self::form($this->id('As')), 'version' => 1])->assertConflict()->assertJsonPath('code', 'metal_locked');
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'name' => 'Antimony (total)']))->assertOk();

        $this->by($this->admin)->ask('DELETE', self::METALS."/{$metal['id']}", ['version' => 2, 'reason' => 'Wrong one'])->assertConflict()->assertJsonPath('code', 'metal_in_use')->assertJsonPath('data.uses', ['results']);
        $this->act('archive', $metal)->assertOk()->assertJsonPath('data.state', 'archived');

        // Old records keep it; nothing new can choose it, and its symbol is free for the right one.
        $this->by($this->manager)->ask('GET', '/measurements')->assertOk()->assertJsonPath('meta.total', 1);
        $this->targets([$metal['id']])->assertUnprocessable();
        $this->by($this->owner->user)->ask('POST', '/measurements', ['sample_id' => $sample->id, 'heavy_metal_id' => $metal['id'], 'measured_value' => 1, 'unit' => 'mg/L'])->assertUnprocessable();
        $right = $this->own();
        $this->assertNotSame($metal['id'], $right['id']);
        $this->by($this->admin)->act('restore', $metal)->assertConflict()->assertJsonPath('code', 'metal_exists');
        $this->assertDatabaseHas('measurements', ['sample_id' => $sample->id, 'heavy_metal_id' => $metal['id']]);
    }

    public function test_an_unused_metal_can_be_deleted_and_its_history_stays(): void
    {
        $metal = $this->own();
        $this->by($this->admin)->ask('DELETE', self::METALS."/{$metal['id']}", ['version' => 1, 'reason' => 'Added by mistake'])->assertOk();
        $this->ask('GET', self::METALS."/{$metal['id']}")->assertNotFound();
        $this->assertSame(['deleted', 'created'], MetalVersion::query()->where('heavy_metal_id', $metal['id'])->orderByDesc('version')->pluck('action')->all());
        $this->own();
    }

    public function test_a_value_without_a_source_is_not_verified_and_stops_the_confirmation(): void
    {
        $metal = $this->own(['values' => [['field' => 'atomic_weight', 'value' => '121.76']]]);
        $this->assertSame([null, null, null], array_values(array_intersect_key(collect($metal['values'])->firstWhere('field', 'atomic_weight'), ['source_name' => 0, 'checked_on' => 0, 'checked_by' => 0])));
        $this->assertContains('atomic_weight', $metal['missing']);
        $this->by($this->admin)->act('verify', $metal)->assertConflict()->assertJsonPath('code', 'metal_unsourced');
    }

    public function test_the_second_editor_is_told_and_nothing_is_lost(): void
    {
        $metal = $this->own();
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'name_bn' => 'first']))->assertOk();
        $this->by($this->admin)->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'name_bn' => 'second']))->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->assertSame('first', HeavyMetal::query()->findOrFail($metal['id'])->name_bn);
    }

    public function test_a_finished_result_keeps_the_version_of_its_metal(): void
    {
        $metal = $this->own();
        $this->results($done = $this->sample(), ['Sb' => 0.1], attributes: ['validation_status' => 'approved']);
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'values' => [self::value('atomic_weight', '100')]]))->assertOk();
        $this->results($new = $this->sample(), ['Sb' => 0.1]);
        $version = fn ($sample) => (int) DB::table('measurements')->where('sample_id', $sample->id)->value('metal_version');
        $this->assertSame([1, 2], [$version($done), $version($new)]);

        // Shown in µmol/L, each with the weight it was made with.
        $this->by($this->admin)->ask('PUT', self::METALS."/{$metal['id']}/settings", ['version' => 0, 'display_units' => ['surface_water' => 'umol/L']])->assertOk();
        $shown = collect($this->ask('GET', '/measurements')->assertOk()->json('data'))->pluck('shown_as.value', 'sample_id');
        $this->assertSame(['0.8212877792378449', '1'], [$shown[$done->id], $shown[$new->id]]);
        $this->assertEquals([0.1, 0.1], DB::table('measurements')->pluck('measured_value')->map(floatval(...))->all());
    }
}
