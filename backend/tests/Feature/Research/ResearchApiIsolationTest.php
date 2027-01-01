<?php

namespace Tests\Feature\Research;

use App\Models;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every endpoint of the research modules, called by a person of organization A with the
 * IDs of organization B and of a project of A that is not theirs.
 */
class ResearchApiIsolationTest extends ResearchTestCase
{
    /** module => [model, text column] */
    private const MODULES = [
        'projects' => [Project::class, 'name'], 'sites' => [Models\SamplingSite::class, 'site_name'], 'samples' => [Models\Sample::class, 'sample_code'],
        'sample-transfers' => [Models\SampleTransfer::class, 'to_location'], 'measurements' => [Models\Measurement::class, 'remarks'], 'qaqc-records' => [Models\QAQCRecord::class, 'parameter'],
        'datasets' => [Models\Dataset::class, 'name'], 'analyses' => [Models\Analysis::class, 'name'], 'index-results' => [Models\IndexResult::class, 'classification'],
        'reports' => [Models\Report::class, 'title'], 'research-notes' => [Models\ResearchNote::class, 'title'], 'citations' => [Models\Citation::class, 'title'], 'tasks' => [Models\ProjectTask::class, 'title'],
    ];

    private const LABORATORY = ['laboratories' => [Models\Laboratory::class, 'name'], 'instruments' => [Models\Instrument::class, 'name'], 'analytical-methods' => [Models\AnalyticalMethod::class, 'name']];

    /** Actions on one record, besides GET, PUT and DELETE. */
    private const ACTIONS = [
        'projects' => [
            ['GET', '/members'], ['POST', '/members'], ['DELETE', '/members/1'], ['GET', '/candidates'], ['GET', '/progress'], ['GET', '/activity'],
            ['POST', '/status'], ['POST', '/archive'], ['POST', '/restore'], ['POST', '/duplicate'],
            ['GET', '/sites'], ['POST', '/sites'], ['GET', '/sites/check'], ['POST', '/sites/import'], ['GET', '/sampling-plans'], ['POST', '/sampling-plans'],
            ['GET', '/samples'], ['POST', '/samples'], ['GET', '/samples/summary'], ['GET', '/samples/options'], ['POST', '/samples/check'],
            ['GET', '/objectives'], ['POST', '/objectives'], ['PUT', '/objectives/order'], ['PUT', '/objectives/1'], ['DELETE', '/objectives/1'], ['PUT', '/objectives/1/status'],
            ['GET', '/study-area'], ['PUT', '/study-area'],
            ['GET', '/milestones'], ['POST', '/milestones'], ['POST', '/milestones/starter'], ['PUT', '/milestones/1'], ['DELETE', '/milestones/1'], ['PUT', '/milestones/1/status'],
        ],
        'sites' => [
            ['GET', '/depths'], ['PUT', '/depths'], ['GET', '/history'], ['POST', '/archive'], ['POST', '/restore'], ['GET', '/notes'], ['POST', '/notes'], ['PUT', '/notes/1'], ['DELETE', '/notes/1'],
            ['GET', '/photos'], ['POST', '/photos'], ['PUT', '/photos/1'], ['DELETE', '/photos/1'], ['GET', '/photos/1/image'],
        ],
        'samples' => [
            ['GET', '/history'], ['PUT', '/status'], ['PUT', '/readings'], ['POST', '/containers'], ['PUT', '/containers/1'], ['DELETE', '/containers/1'],
            ['GET', '/photos'], ['POST', '/photos'], ['DELETE', '/photos/1'], ['GET', '/photos/1/image'],
        ],
        'measurements' => [['POST', '/sign-off'], ['POST', '/review']], 'qaqc-records' => [['POST', '/review']],
        'datasets' => [['GET', '/download'], ['POST', '/versions']], 'analyses' => [['POST', '/run']],
        'reports' => [['POST', '/submit'], ['POST', '/review'], ['POST', '/refresh'], ['GET', '/export']], 'tasks' => [['POST', '/done']],
    ];

    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->b = Organization::factory()->create();
        Models\Role::findBySlug('researcher')->permissions()->sync(Models\Permission::query()->where('slug', '!=', 'projects.view_all')->pluck('id'));
    }

    public static function modules(): array
    {
        $names = [...array_keys(self::MODULES), ...array_keys(self::LABORATORY)];

        return array_combine($names, array_map(fn ($name) => [$name], $names));
    }

    private function record(string $module, Organization $organization, string $text): Model
    {
        [$class, $column] = self::MODULES[$module] ?? self::LABORATORY[$module];

        return $this->inOrganization($organization, fn () => $class::factory()->create([$column => $text, ...($module === 'qaqc-records' ? ['sample_id' => Models\Sample::factory()->create()->id] : [])]));
    }

    #[DataProvider('modules')]
    public function test_records_of_others_cannot_be_listed_found_opened_changed_or_used(string $module): void
    {
        $foreign = $this->record($module, $this->b, 'foreign secret');
        $others = [$foreign, ...(isset(self::MODULES[$module]) ? [$this->record($module, $this->org, 'hidden secret')] : [])];
        $this->actAs($this->researcher);
        $total = $this->ask('GET', "/{$module}")->assertOk()->assertDontSee('secret')->json('meta.total');
        $this->ask('GET', "/{$module}?search=secret")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->assertSame($module === 'projects' ? 1 : 0, $total);
        $this->assertStringNotContainsString('secret', $this->ask('GET', "/{$module}/export")->assertOk()->streamedContent());
        $missing = $this->ask('GET', "/{$module}/999999")->assertNotFound()->json();
        $before = DB::table($foreign->getTable())->orderBy('id')->get();

        foreach ($others as $record) {
            // Instruments are retired and published methods replaced; nobody deletes them.
            foreach ([['GET', ''], ['PUT', ''], ...(in_array($module, ['instruments', 'analytical-methods'], true) ? [] : [['DELETE', '']]), ...(self::ACTIONS[$module] ?? [])] as [$method, $path]) {
                $answer = $this->ask($method, "/{$module}/{$record->id}{$path}", ['title' => 'x', 'name' => 'x', 'reason' => 'x', 'decision' => 'approved'])->assertNotFound();
                $this->assertSame($missing, $answer->json(), "{$method} {$path}");
            }
            if ($module !== 'projects' && isset(self::MODULES[$module])) {
                $this->ask('GET', "/{$module}?project_id={$record->projectId()}")->assertJsonCount(0, 'data');
            }
        }
        $this->assertEquals($before, DB::table($foreign->getTable())->orderBy('id')->get());
        // The same address in the other organization: no membership there.
        $this->ask('GET', "/{$module}/{$foreign->id}", organization: $this->b->id)->assertNotFound()->assertJsonPath('code', 'organization_not_found');
    }

    public function test_ids_of_others_in_the_body_are_refused_everywhere(): void
    {
        $hidden = Models\Sample::factory()->create();
        $foreign = Models\Sample::factory()->create(['organization_id' => $this->b->id]);
        $foreignLab = Models\Laboratory::factory()->create(['organization_id' => $this->b->id]);
        $foreignMethod = Models\AnalyticalMethod::factory()->create(['organization_id' => $this->b->id]);
        $sample = $this->sample();
        $counts = fn () => collect(['sampling_sites', 'samples', 'sample_transfers', 'measurements', 'qaqc_records', 'datasets', 'analyses', 'reports', 'research_notes', 'citations', 'attachments', 'project_tasks', 'instruments', 'projects', 'laboratories', 'analytical_methods'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $standard = DB::table('standards')->value('id');
        $metal = DB::table('heavy_metals')->value('id');
        $before = $counts();
        $this->actAs($this->researcher);

        foreach ([$hidden, $foreign] as $record) {
            $project = $record->project_id;
            $result = ['heavy_metal_id' => $metal, 'measured_value' => 1, 'unit' => 'mg/L', 'measurement_date' => '2026-01-01', 'laboratory_id' => $foreignLab->id, 'analytical_method_id' => $foreignMethod->id];
            foreach ([
                ["/projects/{$project}/sites", ['site_name' => 'x', 'site_type' => 'river', 'latitude' => 1, 'longitude' => 1]],
                ["/projects/{$project}/samples", ['sampling_site_id' => $record->sampling_site_id, 'sample_type' => 'soil', 'status' => 'planned']],
                ["/projects/{$this->project->id}/samples", ['sampling_site_id' => $record->sampling_site_id, 'sample_type' => 'soil', 'status' => 'planned']],
                ['/measurements', ['sample_id' => $record->id, ...$result]],
                ['/measurements', ['sample_id' => $sample->id, ...$result]],
                ['/qaqc-records', ['sample_id' => $record->id, 'laboratory_id' => $foreignLab->id, 'record_type' => 'blank', 'parameter' => 'Pb']],
                ['/analyses', ['project_id' => $project, 'medium' => 'water', 'analysis_type' => 'correlation', 'name' => 'x']],
                ['/index-runs', ['project_id' => $project, 'medium' => 'water', 'standard_id' => $standard]],
                ['/reports', ['project_id' => $project, 'title' => 'x', 'report_type' => 'project_report']],
                ['/research-notes', ['project_id' => $project, 'title' => 'x', 'content' => 'x']],
                ['/citations', ['project_id' => $project, 'title' => 'x']],
                ['/tasks', ['project_id' => $project, 'kind' => 'task', 'title' => 'x']],
                ['/datasets', ['project_id' => $project, 'name' => 'x', 'source_type' => 'upload', 'file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n1,2\n")]],
                ["/laboratories/{$foreignLab->id}/instruments", ['name' => 'x', 'instrument_type' => 'ICP-MS', 'no_serial_reason' => 'x']],
                ['/attachments', ['type' => 'sample', 'id' => $record->id]],
            ] as [$path, $body]) {
                $answer = $this->ask('POST', $path, $body);
                $this->assertContains($answer->status(), [403, 404, 422], $path);
                // Refused because of the ID, not because something else in the body is wrong.
                $this->assertSame([], array_diff(array_keys($answer->json('errors') ?? []), ['project_id', 'sampling_site_id', 'sample_id', 'laboratory_id', 'analytical_method_id']), $path);
            }
        }
        $this->assertSame($before, $counts());
    }

    public function test_new_records_belong_to_the_organization_of_the_header_whatever_the_body_says(): void
    {
        Models\Role::findBySlug('project_manager')->permissions()->sync(Models\Permission::query()->pluck('id'));
        $this->org->members()->where('user_id', $this->manager->id)->update(['role' => 'admin']);
        $this->actAs($this->manager);
        foreach ([
            'projects' => ['name' => 'Mine', 'description' => 'x', 'start_date' => '2026-01-01'],
            'laboratories' => ['name' => 'Mine', 'laboratory_code' => 'MINE', 'country' => 'BD'],
            'analytical-methods' => ['name' => 'Mine', 'method_code' => 'MINE', 'technique' => 'ICP-MS', 'kind' => 'measurement'],
        ] as $module => $body) {
            $id = $this->ask('POST', "/{$module}", [...$body, 'organization_id' => $this->b->id])->assertCreated()->json('data.id');
            $this->assertSame($this->org->id, DB::table(str_replace('-', '_', $module))->where('id', $id)->value('organization_id'), $module);
        }
    }

    public function test_calculations_maps_reviews_and_notifications_stay_inside(): void
    {
        foreach ([$this->org, $this->b] as $organization) {
            $this->inOrganization($organization, function () {
                $this->results(Models\Sample::factory()->create(['sample_type' => 'surface_water']), ['Pb' => 9.0]);
                Models\Measurement::factory()->create(['measurement_status' => 'completed', 'validation_status' => 'pending', 'remarks' => 'secret']);
            });
        }
        $this->inOrganization($this->b, fn () => $this->researcher->notifications()->create(['id' => fake()->uuid(), 'type' => 'exceedance', 'data' => ['title' => 'secret', 'message' => 'secret']]));
        $this->results($this->sample(), ['Pb' => 0.02]);
        $this->actAs($this->researcher);

        $this->assertSame([0.02], array_column($this->ask('GET', '/gis?metal=Pb&medium=water')->json('data.sites'), 'mean'));
        $this->ask('GET', '/reviews')->assertOk()->assertDontSee('secret');
        $this->ask('GET', '/notifications')->assertOk()->assertDontSee('secret');
        $this->ask('GET', '/anomalies')->assertOk()->assertJsonCount(0, 'data');
        $this->assertEqualsWithDelta(0.02, $this->ask('GET', '/compare?medium=water&group_by=none')->json('data.groups.0.metals.0.max'), 1e-9);
        $this->ask('GET', '/research/summary')->assertJsonPath('data.measurements', 1);
        $this->ask('GET', '/research/overview')->assertJsonPath('data.results.approved', 1)->assertJsonPath('data.results.review', 0)->assertJsonPath('data.metals.rows.0.n', 1)->assertJsonCount(1, 'data.projects');
        $output = $this->ask('POST', '/analyses', ['project_id' => $this->project->id, 'medium' => 'water', 'analysis_type' => 'descriptive_statistics', 'name' => 'x'])->assertCreated()->json('data.output');
        $this->assertEqualsWithDelta(0.02, $output['groups'][0]['metals'][0]['max'], 1e-9);
    }

    public function test_files_and_imports_of_others_are_refused(): void
    {
        Storage::fake('local');
        $own = $this->sample(['sample_code' => 'OWN-1']);
        $file = fn (string $text) => UploadedFile::fake()->createWithContent('data.csv', $text);
        $samples = "site_code,sample_type,status\n%s,soil,planned\n";
        $results = "sample_code,metal,value,unit,date,laboratory_code,method_code\n%s,Pb,1,mg/kg,2026-02-05,%s,%s\n";
        $this->actAs($this->researcher);

        foreach ([$this->org, $this->b] as $organization) {
            // B, or a project of A that is not theirs.
            [$sample, $attachment, $laboratory, $method] = $this->inOrganization($organization, function () {
                $sample = Models\Sample::factory()->create();
                $path = TenantFiles::store(UploadedFile::fake()->createWithContent('secret.csv', 'secret'), 'attachments');

                return [$sample->load('samplingSite'), Models\Attachment::factory()->create(['project_id' => $sample->project_id, 'attachable_type' => 'sample', 'attachable_id' => $sample->id, 'file_path' => $path]),
                    Models\Laboratory::factory()->create(), Models\AnalyticalMethod::factory()->create()];
            });
            $counts = fn () => [DB::table('samples')->count(), DB::table('measurements')->count(), DB::table('attachments')->count()];
            $before = $counts();

            $this->ask('GET', "/attachments?type=sample&id={$sample->id}")->assertNotFound();
            $this->ask('GET', "/attachments/{$attachment->id}/link")->assertNotFound();
            $this->ask('DELETE', "/attachments/{$attachment->id}")->assertNotFound();
            Storage::disk('local')->assertExists($attachment->file_path);

            $import = fn (string $path, int $project, string $text) => $this->post(self::API.$path, ['project_id' => $project, 'file' => $file($text)], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
            foreach ([['/samples/import', sprintf($samples, $sample->samplingSite->site_code)], ['/measurements/import', sprintf($results, $sample->sample_code, $laboratory->laboratory_code, $method->method_code)]] as [$path, $text]) {
                $import($path, $sample->project_id, $text)->assertNotFound();
                $import($path, 999999, $text)->assertNotFound();
                // Codes of others in a file for the own project.
                $answer = $import($path, $this->project->id, $text);
                $path === '/samples/import' ? $answer->assertAccepted()->assertJsonPath('data.imported', 0)->assertJsonPath('data.refused', 1) : $answer->assertUnprocessable();
            }
            if ($organization->is($this->b)) {
                $import('/measurements/import', $this->project->id, sprintf($results, $own->sample_code, $laboratory->laboratory_code, $method->method_code))
                    ->assertUnprocessable()->assertJsonPath('errors.file.0', "Row 2: There is no laboratory \"{$laboratory->laboratory_code}\".");
            }
            $this->assertSame($before, $counts());
        }
    }

    /** A new endpoint fails here until a test proves that it stays inside the organization. */
    public function test_every_research_endpoint_is_proven(): void
    {
        $proven = [
            // test_calculations_maps_reviews_and_notifications_stay_inside
            'GET gis', 'GET reviews', 'GET notifications', 'GET anomalies', 'GET compare', 'GET research/summary', 'GET research/overview',
            // test_ids_of_others_in_the_body_are_refused_everywhere
            'POST index-runs', 'POST attachments',
            // test_files_and_imports_of_others_are_refused
            'GET attachments', 'GET attachments/{}/link', 'DELETE attachments/{}', 'POST samples/import', 'POST measurements/import',
            // test_exports_and_marking_as_read_stay_inside
            'GET gis/export', 'POST notifications/read',
            // Reads nothing of any organization: test_paper_search_sends_only_the_words_and_mutes_work
            'GET papers',
            // ProjectImportTest
            'POST projects/import',
            // SiteAccessTest
            'GET sites/points', 'GET sites/import-template',
            // Sampling\PlanAccessTest
            'GET sampling-visits', 'GET sampling-plans', 'GET sampling-plans/sample-size', 'GET sampling-plans/{}', 'PUT sampling-plans/{}',
            ...array_map(fn (string $path) => "GET sampling-plans/{}/{$path}", ['strata', 'exclusions', 'map', 'generate', 'points', 'visits', 'versions', 'history', 'export']),
            ...array_map(fn (string $path) => "POST sampling-plans/{}/{$path}", ['check', 'generate', 'points', 'points/decide', 'points/suggest', 'points/{}/replace', 'versions', 'approve', 'archive', 'restore', 'create-sites', 'visits']),
            'PUT sampling-plans/{}/strata', 'PUT sampling-plans/{}/exclusions', 'DELETE sampling-plans/{}/generate', 'PUT sampling-plans/{}/points/{}', 'PUT sampling-plans/{}/visits/{}', 'PUT sampling-plans/{}/visits/{}/status',
            // Samples\SampleAccessTest, SampleListTest, SampleImportTest, VisitSamplesTest; SampleHoldingTest for the rules
            'GET samples/summary', 'GET samples/board', 'GET samples/options', 'POST samples/bulk', 'GET samples/import-template', 'GET samples/imports/{}', 'DELETE samples/imports/{}', 'GET visits/{}/samples', 'POST visits/{}/samples',
            'GET samples/filters', 'POST samples/filters', 'DELETE samples/filters/{}', 'GET preservation-rules', 'POST preservation-rules', 'PUT preservation-rules/{}', 'DELETE preservation-rules/{}',
            // Map\MapSitesTest, SurroundingsTest, MapSearchTest; map/areas has only shapes that everybody may see
            'GET map/sites', 'GET map/extent', 'GET map/overlays', 'GET projects/{}/map/sites', 'GET projects/{}/map/extent', 'GET projects/{}/map/overlays', 'GET sites/{}/surroundings', 'GET map/search', 'GET map/areas', 'GET map/areas/{}',
            // Map\MapLayerTest
            'GET map/layers', 'GET projects/{}/map/layers', 'POST projects/{}/map/layers', 'GET map/layers/{}', 'GET map/layers/{}/features', 'GET map/layers/{}/tiles/{}/{}/{}', 'PUT map/layers/{}', 'DELETE map/layers/{}',
            ...array_map(fn (string $action) => "POST map/layers/{}/{$action}", ['file', 'publish', 'archive', 'restore']),
            // Map\MapViewTest
            'GET map/views', 'POST map/views', 'PUT map/views/{}', 'DELETE map/views/{}', 'POST map/exports',
            // Spatial\SpatialAccessTest; Spatial\LiveUpdatesTest for the channels
            'GET projects/{}/spatial-options', 'GET projects/{}/spatial-analyses', 'POST projects/{}/spatial-analyses', 'POST projects/{}/spatial-analyses/check',
            'GET spatial-analyses', 'GET spatial-analyses/{}', 'PUT spatial-analyses/{}', 'GET broadcasting/config', 'POST broadcasting/auth',
            ...array_map(fn (string $path) => "GET spatial-analyses/{}/{$path}", ['status', 'result', 'versions', 'versions/{}/compare', 'history', 'export']),
            ...array_map(fn (string $action) => "POST spatial-analyses/{}/{$action}", ['run', 'cancel', 'snapshot', 'share', 'archive', 'restore', 'export']),
            ...array_keys(\Tests\Feature\Tracking\TrackingAccessTest::ENDPOINTS),
            ...array_keys(\Tests\Feature\Field\FieldAccessTest::ENDPOINTS),
            ...array_keys(\Tests\Feature\Custody\CustodyAccessTest::ENDPOINTS),
            ...array_keys(\Tests\Feature\Metals\MetalAccessTest::ENDPOINTS),
            ...array_keys(\Tests\Feature\Laboratory\LaboratoryAccessTest::ENDPOINTS),
        ];
        foreach (array_keys(self::modules()) as $module) {
            array_push($proven, "GET {$module}", "POST {$module}", "GET {$module}/export", "GET {$module}/{}", "PUT {$module}/{}", "DELETE {$module}/{}");
            foreach (self::ACTIONS[$module] ?? [] as [$method, $path]) {
                $proven[] = "{$method} {$module}/{}".preg_replace('/\d+/', '{}', $path);
            }
        }
        $routes = collect(app('router')->getRoutes())
            ->filter(fn ($route) => in_array('tenant', $route->gatherMiddleware(), true) && ! str_starts_with($route->uri(), 'api/v1/organizations/'))
            ->map(fn ($route) => $route->methods()[0].' '.preg_replace('/\{\w+\}/', '{}', substr($route->uri(), strlen('api/v1/'))));

        $this->assertGreaterThan(100, $routes->count());
        $this->assertSame([], $routes->diff($proven)->values()->all());
    }

    public function test_exports_and_marking_as_read_stay_inside(): void
    {
        $note = fn () => $this->researcher->notifications()->create(['id' => fake()->uuid(), 'type' => 'exceedance', 'data' => ['title' => 'x', 'message' => 'x']])->id;
        $theirs = $this->inOrganization($this->b, function () use ($note) {
            $sample = Models\Sample::factory()->create(['sample_type' => 'surface_water']);
            $sample->samplingSite->update(['site_name' => 'secret']);
            $this->results($sample, ['Pb' => 9.0]);

            return $note();
        });
        $ours = $note();
        $this->results($this->sample(), ['Pb' => 0.02]);
        $this->actAs($this->researcher);

        $export = $this->ask('GET', '/gis/export?metal=Pb&medium=water')->assertOk();
        $content = $export->baseResponse instanceof StreamedResponse ? $export->streamedContent() : $export->getContent();
        $this->assertStringContainsString('0.02', $content);
        $this->assertStringNotContainsString('secret', $content);

        $this->ask('POST', '/notifications/read', ['id' => $theirs]);
        $this->ask('POST', '/notifications/read');
        $this->assertNotNull(DB::table('notifications')->where('id', $ours)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id', $theirs)->value('read_at'));
    }
}
