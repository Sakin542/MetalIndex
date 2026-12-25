<?php

namespace Tests\Feature\Research;

use App\Models;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** From the project to the report, as each role does it. */
class ResearchWorkflowTest extends ResearchTestCase
{
    public function test_a_manager_starts_a_project_and_chooses_its_people(): void
    {
        $this->actAs($this->manager);
        $id = $this->ask('POST', '/projects', ['name' => 'Soil survey', 'description' => 'Farmland soils', 'start_date' => '2026-01-10'])
            ->assertCreated()->assertJsonPath('data.status', 'planning')->assertJsonPath('data.can.update', true)->json('data.id');
        $this->assertNotEmpty(Project::query()->find($id)->project_code);
        $this->ask('GET', '/projects')->assertOk()->assertJsonCount(2, 'data');

        // Only active members of the organization can join a project.
        $this->ask('POST', "/projects/{$id}/members", ['user_id' => $this->user()->id, 'member_role' => 'viewer'])->assertUnprocessable();
        $this->ask('POST', "/projects/{$id}/members", ['user_id' => $this->researcher->id, 'member_role' => 'researcher'])->assertCreated();
        $this->ask('GET', "/projects/{$id}/members")->assertOk()->assertJsonCount(2, 'data');

        $this->actAs($this->researcher);
        $this->ask('GET', '/projects')->assertJsonCount(2, 'data');
        $this->ask('GET', '/notifications')->assertOk()->assertJsonPath('data.0.kind', 'project_member');
        $this->ask('PUT', "/projects/{$id}", ['name' => 'Mine now'])->assertForbidden();
        $this->ask('POST', '/projects', ['name' => 'X', 'description' => 'x', 'start_date' => '2026-01-10'])->assertForbidden();

        $this->actAs($this->manager);
        $this->ask('DELETE', "/projects/{$id}/members/{$this->researcher->id}")->assertOk();
        $this->ask('DELETE', "/projects/{$id}/members/{$this->manager->id}")->assertUnprocessable(); // the last manager
        $this->actAs($this->researcher);
        $this->ask('GET', "/projects/{$id}")->assertNotFound();
    }

    public function test_a_researcher_registers_sites_and_samples_and_hands_them_over(): void
    {
        $this->actAs($this->researcher);
        $site = $this->ask('POST', '/sampling-sites', [
            'project_id' => $this->project->id, 'site_name' => 'Bridge', 'site_type' => 'river', 'latitude' => 23.71, 'longitude' => 90.4, 'country' => 'BD', 'sampling_environment' => 'water',
        ])->assertCreated()->json('data.id');
        $body = ['project_id' => $this->project->id, 'sampling_site_id' => $site, 'sample_code' => 'W-1', 'sample_type' => 'surface_water', 'collection_date' => '2026-03-01'];
        $sample = $this->ask('POST', '/samples', $body)->assertCreated()->assertJsonPath('data.sampling_site.site_name', 'Bridge')->json('data.id');
        $this->ask('POST', '/samples', $body)->assertUnprocessable()->assertJsonValidationErrors('sample_code');
        $this->ask('POST', '/samples', [...$body, 'sample_code' => 'W-2', 'collection_date' => '2099-01-01'])->assertUnprocessable()->assertJsonValidationErrors('collection_date');
        $this->ask('PUT', "/samples/{$sample}", ['sample_description' => 'Clear'])->assertOk()->assertJsonPath('data.sample_description', 'Clear');

        $transfer = $this->ask('POST', '/sample-transfers', ['sample_id' => $sample, 'to_location' => 'Central laboratory', 'transfer_date' => '2026-03-02'])->assertCreated()->json('data.id');
        $this->assertSame('in_transit', Models\Sample::query()->find($sample)->status->value);

        $this->actAs($this->analyst);
        $this->ask('POST', "/sample-transfers/{$transfer}/receive", ['accepted' => false])->assertUnprocessable()->assertJsonValidationErrors('sample_condition');
        $this->ask('POST', "/sample-transfers/{$transfer}/receive", ['accepted' => true, 'sample_condition' => 'Sealed'])->assertOk();
        $this->assertSame('received', Models\Sample::query()->find($sample)->status->value);
        $this->ask('POST', "/sample-transfers/{$transfer}/receive", ['accepted' => true, 'sample_condition' => 'Again'])->assertConflict();
        $this->assertDatabaseHas('activity_logs', ['organization_id' => $this->org->id, 'action' => 'sample_created', 'subject_id' => $sample]);
    }

    public function test_a_result_is_entered_signed_off_and_approved_and_only_then_used(): void
    {
        $sample = $this->sample();
        $this->actAs($this->analyst);
        $laboratory = $this->ask('POST', '/laboratories', ['name' => 'Central', 'country' => 'BD'])->assertCreated()->json('data.id');
        $method = $this->ask('POST', '/analytical-methods', ['name' => 'ICP-MS', 'technique' => 'ICP-MS'])->assertCreated()->json('data.id');
        $body = [
            'sample_id' => $sample->id, 'heavy_metal_id' => HeavyMetal::query()->where('symbol', 'Pb')->value('id'), 'laboratory_id' => $laboratory, 'analytical_method_id' => $method,
            'measured_value' => 0.05, 'unit' => 'mg/L', 'measurement_date' => '2026-03-05',
        ];
        $this->ask('POST', '/measurements', [...$body, 'unit' => 'mg/kg'])->assertUnprocessable()->assertJsonValidationErrors('unit');
        $this->ask('POST', '/measurements', [...$body, 'measured_value' => null])->assertUnprocessable()->assertJsonValidationErrors('measured_value');
        $id = $this->ask('POST', '/measurements', $body)->assertCreated()->assertJsonPath('data.measurement_status', 'pending')->json('data.id');
        $this->ask('PUT', "/measurements/{$id}", ['measured_value' => 0.06])->assertOk();

        // Nobody approves what is not signed off.
        $this->actAs($this->manager);
        $this->ask('POST', "/measurements/{$id}/review", ['decision' => 'approved'])->assertConflict();
        $this->actAs($this->analyst);
        $this->ask('POST', "/measurements/{$id}/sign-off")->assertOk()->assertJsonPath('data.measurement_status', 'completed');
        // After the sign-off a correction needs a reason, and is kept in the log.
        $this->ask('PUT', "/measurements/{$id}", ['measured_value' => 0.07])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->ask('PUT', "/measurements/{$id}", ['measured_value' => 0.07, 'reason' => 'Dilution factor'])->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'measurement_updated', 'reason' => 'Dilution factor']);
        $this->ask('POST', "/measurements/{$id}/review", ['decision' => 'approved'])->assertForbidden();

        // People without unapproved_data.view do not see it yet.
        $this->actAs($this->viewer);
        $this->ask('GET', '/measurements')->assertOk()->assertJsonCount(0, 'data');
        $this->ask('GET', "/measurements/{$id}")->assertNotFound();

        $this->actAs($this->manager);
        $this->ask('GET', '/reviews')->assertOk()->assertJsonPath('data.measurements.0.id', $id);
        $this->ask('POST', "/measurements/{$id}/review", ['decision' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->ask('POST', "/measurements/{$id}/review", ['decision' => 'approved'])->assertOk()->assertJsonPath('data.validation_status', 'approved');
        $this->ask('PUT', "/measurements/{$id}", ['measured_value' => 1, 'reason' => 'No'])->assertForbidden();

        $this->actAs($this->viewer);
        $this->ask('GET', '/measurements')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can.update', false);
        // 0.07 mg/L is above the WHO value of 0.01 mg/L for lead.
        $this->actAs($this->researcher);
        $this->ask('GET', '/notifications')->assertOk()->assertJsonCount(0, 'data'); // alerts.view belongs to managers
        $this->actAs($this->manager);
        $this->ask('GET', '/notifications')->assertJsonPath('data.0.kind', 'exceedance');
    }

    public function test_import_is_all_or_nothing_and_names_the_rows(): void
    {
        $site = $this->site(['site_code' => 'ST-1']);
        $this->actAs($this->researcher);
        $csv = fn (string $text) => UploadedFile::fake()->createWithContent('field.csv', $text);
        $send = fn (string $path, string $text) => $this->post(self::API.$path, ['project_id' => $this->project->id, 'file' => $csv($text)], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
        $head = "site_code,sample_code,sample_type,collection_date\n";

        $errors = $send('/samples/import', $head."ST-1,A-1,soil,2026-02-01\nST-9,A-2,soil,2026-02-01\nST-1,A-1,soil,not a date\n")->assertUnprocessable()->json('errors.file');
        $this->assertStringContainsString('Row 3', implode(' ', $errors));
        $this->assertStringContainsString('Row 4', implode(' ', $errors));
        $this->assertDatabaseEmpty('samples');
        $send('/samples/import', "code\nX")->assertUnprocessable();
        $send('/samples/import', "\xEF\xBB\xBF".$head."ST-1,A-1,soil,2026-02-01\nST-1,A-2,soil,2026-02-02\n")->assertCreated()->assertJsonPath('data.imported', 2);
        $this->assertSame(2, $site->samples()->count());

        $this->actAs($this->analyst);
        Models\Laboratory::factory()->create(['laboratory_code' => 'LAB']);
        Models\AnalyticalMethod::factory()->create(['method_code' => 'ICP']);
        $send('/measurements/import', "sample_code,metal,value,unit,detection_limit,date,laboratory_code,method_code\nA-1,Pb,20.5,mg/kg,,2026-02-05,LAB,ICP\nA-2,Cd,<,mg/kg,0.1,2026-02-05,LAB,ICP\n")
            ->assertCreated()->assertJsonPath('data.imported', 2);
        $this->assertDatabaseHas('measurements', ['value_qualifier' => '<LOD', 'measured_value' => null, 'detection_limit' => 0.1, 'measurement_status' => 'pending']);
        $this->actAs($this->researcher);
        $send('/measurements/import', "sample_code\nA-1\n")->assertForbidden();
    }

    public function test_indices_are_calculated_from_approved_results_with_the_chosen_reference(): void
    {
        $water = $this->sample();
        $this->results($water, ['Pb' => 0.02, 'Cd' => 0.003]);
        $this->results($water, ['As' => 5.0], attributes: ['validation_status' => 'pending']);  // not approved: ignored
        $solid = $this->sample(['sample_type' => 'soil']);
        $this->results($solid, ['Pb' => 40.0, 'Cd' => 0.6], 'mg/kg');
        $this->actAs($this->researcher);
        $standard = fn (string $name) => DB::table('standards')->where('name', 'like', "%{$name}%")->value('id');

        $run = $this->ask('POST', '/index-runs', ['project_id' => $this->project->id, 'medium' => 'water', 'standard_id' => $standard('WHO')])->assertCreated();
        $values = collect($run->json('data.results'))->keyBy('index.code');
        // HEI = 0.02/0.01 + 0.003/0.003 = 3; HPI = (100*200 + 333.3*100) / (100 + 333.3)
        $this->assertEqualsWithDelta(3, $values['HEI']['result_value'], 1e-6);
        $this->assertEqualsWithDelta(123.0769, $values['HPI']['result_value'], 1e-3);
        $this->assertSame('Above critical', $values['HPI']['classification']);
        $this->assertEqualsWithDelta(sqrt((1.5 ** 2 + 2 ** 2) / 2), $values['NEMEROW']['result_value'], 1e-6);

        $run = $this->ask('POST', '/index-runs', ['project_id' => $this->project->id, 'medium' => 'solid', 'standard_id' => $standard('Turekian')])->assertCreated();
        $solidValues = collect($run->json('data.results'));
        $this->assertEqualsWithDelta(2, $solidValues->firstWhere('index.code', 'PLI')['result_value'], 1e-6);   // CF 2 and 2
        $this->assertEqualsWithDelta(log(2 / 1.5, 2), $solidValues->firstWhere('index.code', 'IGEO')['result_value'], 1e-6);
        $this->ask('GET', '/index-results')->assertOk();

        $this->actAs($this->viewer);
        $this->ask('POST', '/index-runs', ['project_id' => $this->project->id, 'medium' => 'water', 'standard_id' => $standard('WHO')])->assertForbidden();
    }

    public function test_statistics_trend_and_prediction(): void
    {
        foreach ([['2026-01-01', 0.01, 0.002], ['2026-01-11', 0.02, 0.004], ['2026-01-21', 0.03, 0.006], ['2026-01-31', 0.04, 0.008]] as [$date, $pb, $cd]) {
            $this->results($this->sample(['collection_date' => $date]), ['Pb' => $pb, 'Cd' => $cd]);
        }
        $this->actAs($this->researcher);
        $run = fn (array $body) => $this->ask('POST', '/analyses', ['project_id' => $this->project->id, 'medium' => 'water', ...$body]);

        $stats = $run(['analysis_type' => 'descriptive_statistics', 'name' => 'Summary'])->assertCreated()->json('data.output.groups.0.metals');
        $lead = collect($stats)->firstWhere('metal', 'Pb');
        $this->assertSame(4, $lead['n']);
        $this->assertEqualsWithDelta(0.025, $lead['mean'], 1e-9);
        $this->assertEqualsWithDelta(0.0129099, $lead['sd'], 1e-6);
        $this->assertEqualsWithDelta(1, collect($run(['analysis_type' => 'correlation', 'name' => 'C'])->json('data.output.pairs'))->firstWhere(fn ($p) => [$p['a'], $p['b']] === ['Pb', 'Cd'])['r'], 1e-9);
        $trend = $run(['analysis_type' => 'trend', 'name' => 'T', 'metal' => 'Pb'])->assertCreated();
        $this->assertEqualsWithDelta(0.001, $trend->json('data.output.slope_per_day'), 1e-9);
        $forecast = $run(['analysis_type' => 'regression', 'name' => 'P', 'metal' => 'Pb', 'horizon_days' => 10])->assertCreated()->json('data.output.forecast');
        $this->assertEqualsWithDelta(0.05, end($forecast)['value'], 1e-9);

        // Running it again keeps the first version.
        $id = $trend->json('data.id');
        $this->ask('POST', "/analyses/{$id}/run")->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(2, Models\AnalysisVersion::query()->where('analysis_id', $id)->count());
        // Nothing to calculate is said, not guessed.
        $this->ask('POST', '/analyses', ['project_id' => $this->project->id, 'medium' => 'solid', 'analysis_type' => 'trend', 'name' => 'E', 'metal' => 'Pb'])->assertUnprocessable();
        $this->actAs($this->manager); // no ai.predictions.run, no analyses.run
        $run(['analysis_type' => 'regression', 'name' => 'P', 'metal' => 'Pb', 'horizon_days' => 10])->assertForbidden();
    }

    public function test_map_data_and_spatial_export(): void
    {
        $this->results($this->sample(['sampling_site_id' => $this->site(['latitude' => 23.5, 'longitude' => 90.1, 'site_name' => 'North'])->id]), ['Pb' => 0.02]);
        $this->actAs($this->viewer);
        $row = $this->ask('GET', '/gis?metal=Pb&medium=water')->assertOk()->assertJsonCount(1, 'data.sites')->json('data.sites.0');
        $this->assertEqualsWithDelta(0.02, $row['mean'], 1e-9);
        $this->assertEqualsWithDelta(2, $row['ratio'], 1e-9);
        $this->ask('GET', '/gis/export?metal=Pb&medium=water')->assertForbidden();
        $this->actAs($this->researcher);
        $geo = json_decode($this->ask('GET', '/gis/export?metal=Pb&medium=water')->assertOk()->streamedContent(), true);
        $this->assertSame([90.1, 23.5], $geo['features'][0]['geometry']['coordinates']);
    }

    public function test_a_report_is_frozen_reviewed_and_published(): void
    {
        $this->results($this->sample(), ['Pb' => 0.02]);
        Storage::fake('local');
        $this->actAs($this->researcher);
        $id = $this->ask('POST', '/reports', ['project_id' => $this->project->id, 'title' => 'River 2026', 'report_type' => 'project_report'])
            ->assertCreated()->assertJsonPath('data.content.counts.results', 1)->json('data.id');
        $this->results($this->sample(), ['Pb' => 0.04]);
        $this->ask('GET', "/reports/{$id}")->assertJsonPath('data.content.counts.results', 1); // does not change by itself

        $this->actAs($this->viewer);
        $this->ask('GET', "/reports/{$id}")->assertNotFound();
        $this->actAs($this->researcher);
        $this->ask('POST', "/reports/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->ask('POST', "/reports/{$id}/review", ['decision' => 'approved'])->assertForbidden();
        $this->actAs($this->manager);
        $this->ask('POST', "/reports/{$id}/review", ['decision' => 'returned', 'comment' => 'Add the soil data'])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->actAs($this->researcher);
        $this->ask('GET', '/notifications')->assertJsonPath('data.0.message', 'Add the soil data');
        $this->ask('POST', "/reports/{$id}/submit")->assertOk();
        $this->actAs($this->manager);
        $this->ask('POST', "/reports/{$id}/review", ['decision' => 'approved'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->ask('PUT', "/reports/{$id}", ['title' => 'Changed'])->assertConflict();
        $this->actAs($this->viewer);
        $this->ask('GET', "/reports/{$id}")->assertOk();
        $this->assertStringContainsString('Pb', $this->ask('GET', "/reports/{$id}/export")->assertOk()->streamedContent());
    }

    public function test_datasets_keep_every_version_and_files_stay_private(): void
    {
        Storage::fake('local');
        $file = fn (string $text) => UploadedFile::fake()->createWithContent('data.csv', $text);
        $here = ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json'];
        $this->actAs($this->researcher);
        $id = $this->post(self::API.'/datasets', ['project_id' => $this->project->id, 'name' => 'Raw', 'source_type' => 'upload', 'file' => $file("a,b\n1,2\n")], $here)
            ->assertCreated()->assertJsonPath('data.record_count', 1)->json('data.id');
        $this->post(self::API."/datasets/{$id}/versions", ['file' => $file("a,b\n1,2\n3,4\n"), 'change_summary' => 'More rows'], $here)->assertCreated()->assertJsonPath('data.versions.1.version_number', 2);
        $this->assertSame("a,b\n1,2\n", $this->ask('GET', "/datasets/{$id}/download?version=1")->assertOk()->streamedContent());

        $this->actAs($this->viewer);
        $this->ask('GET', "/datasets/{$id}/download")->assertNotFound(); // still a draft
        $this->actAs($this->owner);
        $this->ask('PUT', "/datasets/{$id}", ['status' => 'published'])->assertOk();
        $this->actAs($this->viewer);
        $this->ask('GET', "/datasets/{$id}/download")->assertOk();
    }

    public function test_notes_citations_files_tasks_and_quality_records(): void
    {
        Storage::fake('local');
        $this->actAs($this->researcher);
        $note = $this->ask('POST', '/research-notes', ['project_id' => $this->project->id, 'title' => 'Idea', 'content' => 'Tannery upstream', 'is_private' => true])->assertCreated()->json('data.id');
        $this->ask('POST', '/citations', ['project_id' => $this->project->id, 'title' => 'Shale', 'doi' => 'https://doi.org/10.1/X'])->assertCreated()->assertJsonPath('data.doi', '10.1/x');
        $this->post(self::API.'/attachments', ['type' => 'research_note', 'id' => $note, 'file' => UploadedFile::fake()->create('n.pdf', 5, 'application/pdf')], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json'])->assertCreated();
        $this->ask('GET', "/attachments?type=research_note&id={$note}")->assertJsonCount(1, 'data');

        $this->actAs($this->manager);
        $this->ask('GET', "/research-notes/{$note}")->assertNotFound();
        $this->ask('GET', "/attachments?type=research_note&id={$note}")->assertNotFound();
        $task = $this->ask('POST', '/tasks', ['project_id' => $this->project->id, 'kind' => 'sampling', 'title' => 'Sample the bridge', 'assigned_to' => $this->researcher->id, 'due_date' => '2027-01-10'])->assertCreated()->json('data.id');
        $this->actAs($this->analyst);
        $this->ask('POST', "/tasks/{$task}/done")->assertForbidden();
        $this->actAs($this->researcher);
        $this->ask('GET', '/tasks?mine=1')->assertJsonCount(1, 'data');
        $this->ask('POST', "/tasks/{$task}/done")->assertOk()->assertJsonPath('data.status', 'done');

        $sample = $this->sample();
        $this->actAs($this->analyst);
        $laboratory = Models\Laboratory::factory()->create();
        $record = $this->ask('POST', '/qaqc-records', ['sample_id' => $sample->id, 'laboratory_id' => $laboratory->id, 'record_type' => 'certified_reference_material', 'parameter' => 'Pb', 'expected_value' => 10, 'observed_value' => 9.5])->assertCreated()->json('data.id');
        $this->ask('POST', "/qaqc-records/{$record}/review", ['result_status' => 'pass'])->assertOk();
        $this->ask('POST', "/qaqc-records/{$record}/review", ['result_status' => 'fail'])->assertConflict();
    }

    public function test_paper_search_sends_only_the_words_and_mutes_work(): void
    {
        Http::fake(['api.openalex.org/*' => Http::response(['results' => [['id' => 'W1', 'display_name' => 'Lead in rivers', 'publication_year' => 2020, 'doi' => 'https://doi.org/10.1/abc', 'authorships' => [['author' => ['display_name' => 'A. Author']]], 'cited_by_count' => 3]]])]);
        $this->actAs($this->researcher);
        $this->ask('GET', '/papers?query=lead+river')->assertOk()->assertJsonPath('data.0.title', 'Lead in rivers')->assertJsonPath('data.0.authors', 'A. Author');
        Http::assertSent(fn ($r) => array_diff(array_keys($r->data()), ['search', 'per-page', 'select']) === [] && ! str_contains($r->url(), 'example'));
        $this->actAs($this->viewer);
        $this->ask('GET', '/papers?query=lead')->assertForbidden();

        $this->ask('PUT', '/auth/notification-preferences', ['muted' => ['task_assigned', 'nonsense']])->assertUnprocessable();
        $this->ask('PUT', '/auth/notification-preferences', ['muted' => ['task_assigned']])->assertOk()->assertJsonPath('data.muted', ['task_assigned']);
        $this->actAs($this->manager);
        $this->ask('POST', '/tasks', ['project_id' => $this->project->id, 'kind' => 'task', 'title' => 'Read', 'assigned_to' => $this->viewer->id])->assertCreated();
        $this->actAs($this->viewer);
        $this->ask('GET', '/notifications')->assertJsonCount(0, 'data');
    }

    public function test_the_overview_counts_only_what_the_person_sees(): void
    {
        $this->results($this->sample(), ['Pb' => 0.02]);
        $this->inOrganization(Models\Organization::factory()->create(), fn () => Models\Measurement::factory()->create());
        Models\Sample::factory()->create(); // another project
        $this->actAs($this->viewer);
        $this->ask('GET', '/research/summary')->assertOk()->assertJsonPath('data.projects', 1)->assertJsonPath('data.samples', 1)->assertJsonPath('data.measurements', 1);
        $this->actAs($this->owner);
        $this->ask('GET', '/research/summary')->assertJsonPath('data.projects', 2)->assertJsonPath('data.samples', 2);
        $this->assertNotNull(TenantContext::current()->id());
    }

    public function test_the_dashboard_shows_months_states_and_metals_of_what_the_person_sees(): void
    {
        $sample = $this->sample(['collection_date' => today()->startOfMonth(), 'status' => 'analyzed']);
        $this->results($sample, ['Pb' => 0.03, 'Cd' => 0.001], attributes: ['measurement_date' => today()->startOfMonth()]);
        $this->results($sample, ['Cr' => 0.01], attributes: ['validation_status' => 'pending']);
        $this->results($sample, ['As' => null], attributes: ['measurement_status' => 'pending', 'validation_status' => 'pending', 'value_qualifier' => null]);
        $this->sample(['collection_date' => today()->subYears(2), 'status' => 'collected']);
        $this->results(Models\Sample::factory()->create(['sample_type' => 'surface_water', 'collection_date' => today()]), ['Pb' => 9.0]); // another project
        $this->inOrganization(Models\Organization::factory()->create(), fn () => $this->results(Models\Sample::factory()->create(['sample_type' => 'surface_water', 'collection_date' => today()]), ['Pb' => 9.0]));

        $this->actAs($this->researcher);
        $data = $this->ask('GET', '/research/overview')->assertOk()->json('data');
        $this->assertCount(12, $data['months']);
        $this->assertSame(['month' => today()->format('Y-m'), 'samples' => 1], array_slice($data['months'][11], 0, 2));
        $this->assertSame(1, array_sum(array_column($data['months'], 'samples')));
        $this->assertSame(['sign_off' => 1, 'review' => 1, 'approved' => 2, 'flagged' => 0, 'rejected' => 0], $data['results']);
        $this->assertSame([1, 1], [$data['samples']['collected'], $data['samples']['analyzed']]);
        $this->assertSame(['Pb', 'Cd'], array_column($data['metals']['rows'], 'metal')); // the highest compared with its limit first
        $this->assertEqualsWithDelta(3.0, $data['metals']['rows'][0]['ratio'], 1e-9);
        $this->assertSame(1, $data['metals']['rows'][0]['above']);
        $this->assertSame([['River study', 2, 4, 2]], array_map(fn ($p) => [$p['name'], $p['samples'], $p['results'], $p['approved']], $data['projects']));

        $this->actAs($this->viewer); // only approved results
        $this->ask('GET', '/research/overview')->assertOk()->assertJsonPath('data.results.approved', 2)->assertJsonPath('data.results.review', 0)->assertJsonPath('data.projects.0.results', 2);
    }

    public function test_the_dashboard_is_empty_without_data(): void
    {
        $this->actAs($this->researcher);
        $this->ask('GET', '/research/overview')->assertOk()->assertJsonPath('data.metals', null)->assertJsonPath('data.results.approved', 0);
    }
}
