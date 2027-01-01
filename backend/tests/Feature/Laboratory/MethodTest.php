<?php

namespace Tests\Feature\Laboratory;

use App\Models\AnalysisUse;
use App\Models\AnalyticalMethod;
use App\Models\LaboratoryMethodVersion;
use App\Support\Laboratory\StandardMethods;

/** The catalogue of published methods, and the versions of a laboratory. */
class MethodTest extends LaboratoryTestCase
{
    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function row(array $values = []): array
    {
        return ['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'unit' => 'ug/L', 'detection_limit' => 0.1, 'quantification_limit' => 0.5, ...$values];
    }

    public function test_the_catalogue_has_the_metals_of_each_document_and_is_installed_once(): void
    {
        $this->catalogue('EPA 200.8');
        $this->catalogue('EPA 200.8');
        $this->assertSame(11, AnalyticalMethod::query()->whereNull('organization_id')->count());
        $rows = collect($this->by($this->viewer)->ask('GET', '/analytical-methods?per_page=50')->assertOk()->json('data'))->keyBy('method_code');
        $symbols = fn (string $code) => collect($rows[$code]['metals'])->pluck('symbol')->sort()->values()->all();
        $this->assertNotContains('Fe', $symbols('EPA 200.8'));
        $this->assertSame([['Hg'], ['Hg'], ['CrVI'], ['CrVI'], ['CrVI'], ['CrVI']], array_map($symbols, ['EPA 245.1', 'EPA 1631', 'EPA 218.6', 'EPA 3060A', 'EPA 7196A', 'EPA 7199']));
        $this->assertNotContains('Mo', $symbols('EPA 6020B'));
        $this->assertNotContains('Hg', $symbols('EPA 3050B'));
        foreach (['EPA 7196A', 'EPA 7199'] as $code) {
            $this->assertStringContainsString('only after digestion with EPA 3060A', $rows[$code]['scope_note']);
        }
        foreach (StandardMethods::all() as $method) {
            $this->assertStringStartsWith('https://www.epa.gov/', $rows[$method['method_code']]['source_url']);
            $this->assertSame('2027-01-01', $rows[$method['method_code']]['checked_on']);
        }
        $this->by($this->quality)->ask('PUT', "/analytical-methods/{$rows['EPA 200.8']['id']}", ['name' => 'x', 'version' => $rows['EPA 200.8']['version']])->assertForbidden();
        $own = ['method_code' => 'ISO 1', 'name' => 'Paid standard', 'kind' => 'measurement', 'technique' => 'ICP-MS', 'revision' => '2016', 'metals' => [['heavy_metal_id' => $this->id('Pb')]], 'checked' => true];
        $this->ask('POST', '/analytical-methods', $own)->assertCreated()->assertJsonPath('data.checked_by', $this->quality->name)->assertJsonPath('data.revision', '2016');
        $this->ask('POST', '/analytical-methods', $own)->assertUnprocessable()->assertJsonValidationErrors('method_code');
        $this->by($this->analyst)->ask('POST', '/analytical-methods', [...$own, 'method_code' => 'ISO 2'])->assertForbidden();
    }

    public function test_only_the_listed_changes_of_state_happen(): void
    {
        $method = $this->draftMethod();
        $id = $method['versions'][0]['id'];
        $this->by($this->quality);
        foreach (['submit' => ['draft'], 'approve' => ['in_review'], 'return' => ['in_review']] as $action => $from) {
            foreach (['draft', 'in_review', 'approved', 'replaced'] as $state) {
                LaboratoryMethodVersion::query()->whereKey($id)->toBase()->update(['state' => $state, 'version' => 1, 'submitted_by' => null, 'approved_by' => null]);
                $this->by($action === 'submit' ? $this->analyst : $this->quality);
                $this->assertSame(in_array($state, $from, true) ? 200 : 409, $this->ask('POST', "/method-versions/{$id}/{$action}", ['version' => 1, 'reason' => 'x'])->status(), "{$action} from {$state}");
            }
        }
    }

    public function test_another_person_approves_and_the_approved_version_is_locked(): void
    {
        $method = $this->draftMethod();
        $v = $method['versions'][0];
        $this->by($this->head)->ask('POST', "/method-versions/{$v['id']}/submit", ['version' => $v['version']])->assertOk();
        $now = LaboratoryMethodVersion::query()->findOrFail($v['id'])->version;
        $this->ask('POST', "/method-versions/{$v['id']}/approve", ['version' => $now])->assertForbidden()->assertJsonPath('code', 'own_version'); // submitted it
        $this->by($this->analyst)->ask('POST', "/method-versions/{$v['id']}/approve", ['version' => $now])->assertForbidden();
        $this->ask('PUT', "/method-versions/{$v['id']}", ['sop_number' => 'x', 'version' => $now])->assertConflict()->assertJsonPath('code', 'version_locked');
        $this->by($this->quality)->ask('POST', "/method-versions/{$v['id']}/approve", ['version' => $now])->assertOk()->assertJsonPath('data.versions.0.approved_by', $this->quality->name);
        $this->ask('POST', "/method-versions/{$v['id']}/approve", ['version' => $now])->assertOk(); // pressed twice
        $now = LaboratoryMethodVersion::query()->findOrFail($v['id'])->version;
        $this->by($this->analyst)->ask('PUT', "/method-versions/{$v['id']}", ['sop_number' => 'x', 'version' => $now])->assertConflict()->assertJsonPath('code', 'version_locked');
        $this->ask('PUT', "/method-versions/{$v['id']}/performances", ['rows' => [$this->row()], 'version' => $now])->assertConflict();
        $this->upload('/laboratory-files', ['purpose' => 'sop', 'id' => $v['id'], 'file' => self::pdf()])->assertForbidden();
        // Not even in the code: an approved version is part of the history.
        $this->expectException(\Throwable::class);
        LaboratoryMethodVersion::query()->findOrFail($v['id'])->fill(['technique' => 'Other'])->save();
    }

    public function test_old_work_keeps_the_version_it_used(): void
    {
        $method = $this->approvedMethod();
        $first = $method['versions'][0]['id'];
        $this->authorizes($this->analyst, $method['id']);
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $start = fn (int $version) => $this->by($this->analyst)->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->id('Pb')], 'reason' => 'ok', 'laboratory_method_version_id' => $version]);
        $use = $start($first)->assertCreated()->json('data.id');
        $this->act('POST', "/analysis-uses/{$use}/end", ['outcome' => 'returned', 'amount' => 1, 'unit' => 'mL'])->assertOk();

        $next = $this->act('POST', "/laboratory-methods/{$method['id']}/versions", ['reason' => 'New column'])->assertCreated()->assertJsonPath('data.versions.0.number', 2)->json('data.versions.0');
        $this->act('POST', "/laboratory-methods/{$method['id']}/versions", ['reason' => 'Again'])->assertConflict()->assertJsonPath('code', 'draft_exists');
        $this->ask('POST', "/method-versions/{$next['id']}/submit", ['version' => $next['version']])->assertOk();
        $this->by($this->quality)->ask('POST', "/method-versions/{$next['id']}/approve", ['version' => $next['version'] + 1])->assertOk();
        $this->assertSame(['replaced', 'approved'], LaboratoryMethodVersion::query()->orderBy('id')->get()->map(fn ($v) => $v->state->value)->all());
        $this->assertSame($first, AnalysisUse::query()->findOrFail($use)->laboratory_method_version_id);
        $start($first)->assertConflict()->assertJsonPath('code', 'version_not_approved');
        $start($next['id'])->assertCreated();
    }

    public function test_a_method_for_total_chromium_is_never_offered_for_chromium_vi(): void
    {
        $six = $this->id('CrVI');
        $total = $this->catalogue('EPA 200.8');
        $new = fn (array $v) => $this->by($this->analyst)->act('POST', $this->lab('/methods'), ['sample_types' => ['groundwater'], ...$v]);
        $new(['analytical_method_id' => $total, 'metal_ids' => [$six]])->assertUnprocessable()->assertJsonValidationErrors('metal_ids');
        $new(['code' => 'OWN', 'name' => 'Own', 'metal_ids' => [$this->id('Cr'), $six]])->assertUnprocessable()->assertJsonValidationErrors('metal_ids');
        $cr = $this->approvedMethod(['Cr'], ['analytical_method_id' => $total]);
        $search = fn (int $metal) => $this->ask('GET', "/capabilities?metal_id={$metal}&sample_type=groundwater")->assertOk()->json('data');
        $this->assertCount(1, $search($this->id('Cr')));
        $this->assertSame([], $search($six));
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $this->authorizes($this->analyst, $cr['id']);
        $this->by($this->analyst)->ask('GET', "/containers/{$a}/analysis-options?metal_ids[]={$six}")->assertJsonCount(0, 'data.methods');
        $this->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$six], 'reason' => 'ok', 'laboratory_method_version_id' => $cr['versions'][0]['id']])->assertUnprocessable()->assertJsonValidationErrors('metal_ids');
        $vi = $this->approvedMethod(['CrVI'], ['analytical_method_id' => $this->catalogue('EPA 218.6')]);
        $this->assertSame([$vi['id']], array_column($search($six)[0]['methods'], 'id'));
    }

    public function test_numbers_that_cannot_be_right_are_refused(): void
    {
        $i = $this->instrument();
        $v = $this->draftMethod(['Pb'], ['sample_types' => ['groundwater', 'soil'], 'instrument_ids' => [$i->id]])['versions'][0];
        $save = fn (array ...$rows) => $this->ask('PUT', "/method-versions/{$v['id']}/performances", ['version' => LaboratoryMethodVersion::query()->findOrFail($v['id'])->version, 'rows' => $rows]);
        foreach ([
            'detection_limit' => ['detection_limit' => 1], 'unit' => ['unit' => 'mg/kg'], 'range_max' => ['range_min' => 5, 'range_max' => 5], 'heavy_metal_id' => ['heavy_metal_id' => $this->id('Cd')], 'sample_type' => ['sample_type' => 'sediment', 'unit' => 'mg/kg', 'basis' => 'dry'],
            'basis' => ['sample_type' => 'soil', 'unit' => 'mg/kg'], 'quantification_limit' => ['detection_limit' => null, 'quantification_limit' => null], 'instrument_id' => ['instrument_id' => 999],
        ] as $field => $wrong) {
            $save($this->row($wrong))->assertUnprocessable()->assertJsonValidationErrors("rows.0.{$field}");
        }
        $save($this->row(), $this->row())->assertUnprocessable();
        $save($this->row(), $this->row(['instrument_id' => $i->id, 'quantification_limit' => 0.25]))->assertOk()->assertJsonPath('data.versions.0.performances.1.quantification_limit', '0.25')->assertJsonPath('data.versions.0.performances.0.entered_by', $this->analyst->name);
    }

    /** The WHO guideline for lead in drinking water is stored in mg/L, the laboratory writes ug/L. */
    public function test_the_quantification_limit_is_compared_with_the_stored_limits_in_another_unit(): void
    {
        $limits = \App\Models\StandardLimit::query()->where('heavy_metal_id', $this->id('Pb'))->where('environmental_medium', 'water')->pluck('limit_value');
        $this->assertNotEmpty($limits);
        $low = (float) $limits->min() * 1000; // ug/L
        foreach ([[$low, 'low_enough'], [$low * 1.01, 'too_high'], [null, 'not_set']] as [$loq, $state]) {
            $comparison = $this->approvedMethod(['Pb'], [], [$this->row(['detection_limit' => 0.001, 'quantification_limit' => $loq])])['versions'][0]['performances'][0]['comparison'];
            $this->assertSame($state, $comparison['state'], (string) $loq);
            $state === 'not_set' || $this->assertStringContainsString('mg/L', $comparison['limits'][0]['limit']);
        }
        \App\Models\StandardLimit::query()->where('heavy_metal_id', $this->id('Co'))->toBase()->delete();
        $this->assertSame('no_limit', $this->approvedMethod(['Co'], [], [$this->row(['heavy_metal_id' => $this->id('Co')])])['versions'][0]['performances'][0]['comparison']['state']);
    }

    public function test_drafts_and_sops_are_for_the_people_of_the_laboratory(): void
    {
        $method = $this->draftMethod(['Pb'], ['sop_number' => 'SOP-secret', 'changes' => 'Private change']);
        $file = $this->upload('/laboratory-files', ['purpose' => 'sop', 'id' => $method['versions'][0]['id'], 'file' => self::pdf()])->assertCreated()->json('data.id');
        $this->by($this->viewer)->ask('GET', "/laboratory-methods/{$method['id']}")->assertNotFound();
        $this->ask('GET', "/laboratory-files/{$file}")->assertNotFound();
        $this->by($this->analyst)->ask('POST', "/method-versions/{$method['versions'][0]['id']}/submit", ['version' => $method['versions'][0]['version']])->assertOk();
        $this->by($this->quality)->ask('POST', "/method-versions/{$method['versions'][0]['id']}/approve", ['version' => $method['versions'][0]['version'] + 1])->assertOk();
        foreach ([[$this->viewer, false], [$this->researcher, false], [$this->manager, false], [$this->reader, true]] as [$user, $may]) {
            $text = $this->by($user)->ask('GET', "/laboratory-methods/{$method['id']}")->assertOk()->getContent();
            $this->assertSame([$may, $may], [str_contains($text, 'SOP-secret'), str_contains($text, '"purpose":"sop"')]);
            $this->ask('GET', "/laboratory-files/{$file}")->assertStatus($may ? 200 : 404);
        }
    }
}
