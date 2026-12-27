<?php

namespace Tests\Feature\Sites;

use App\Models\SamplingSite;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/** Sites from CSV files and from the browser, and out again. */
class SiteTransferTest extends SiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs($this->researcher);
    }

    private function upload(string $text, bool $preview = false, array $more = []): TestResponse
    {
        return $this->post(self::API."{$this->path}/sites/import", ['file' => UploadedFile::fake()->createWithContent('sites.csv', $text), 'preview' => $preview ? '1' : '0', ...$more], ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
    }

    private const FILE = "Name;Type;Lat;Long;Planned depths;Well use;Country\n".
        "River one;River;23°42'37.5\"N;90.4074;0-50 cm water;;Bangladesh\n".
        "Well;tube well;-23.5;90.5;;Drinking;\n".
        "No place;River;95;90.5;;;\n".
        "River one;River;23.7104167;90.4074;;;\n".
        "Dump;landfill;23.1;90.1;\"0-30 cm ground; 30-60 cm ground\";;\n".
        "Wrong type;Volcano;23.1;90.1;;;\n";

    public function test_a_preview_saves_nothing_and_the_import_takes_only_valid_rows(): void
    {
        $preview = $this->upload(self::FILE, true)->assertOk()->json('data');
        $this->assertSame(['ready', 'ready', 'invalid', 'invalid', 'ready', 'invalid'], array_column($preview['rows'], 'result'));
        $this->assertSame([2, 3, 4, 5, 6, 7], array_column($preview['rows'], 'row'));
        $this->assertStringContainsString('row 2', $preview['rows'][3]['errors'][0]);
        $this->assertSame('Lat', $preview['columns']['latitude']);
        $this->assertDatabaseCount('sampling_sites', 0);

        $done = $this->upload(self::FILE)->assertOk()->json('data');
        $this->assertSame(['ready' => 0, 'imported' => 3, 'exists' => 0, 'invalid' => 3], $done['counts']);
        $well = SamplingSite::query()->where('site_name', 'Well')->firstOrFail();
        $this->assertSame(['-23.5000000', 'tube_well', ['well_use' => 'drinking'], 'BD', 'imported', 'water'], [$well->latitude, $well->site_type->value, $well->details, $well->country, $well->coordinate_source->value, $well->sampling_environment->value]);
        $this->assertSame('0.5000', SamplingSite::query()->where('site_name', 'River one')->firstOrFail()->depths->sole()->max_depth_m);
        $this->assertDatabaseHas('activity_logs', ['action' => 'sites_imported', 'subject_type' => 'project']);

        // Again: nothing twice.
        $this->assertSame(['ready' => 0, 'imported' => 0, 'exists' => 3, 'invalid' => 3], $this->upload(self::FILE)->json('data.counts'));
        $this->assertDatabaseCount('sampling_sites', 3);
    }

    public function test_columns_with_other_names_are_chosen_by_the_person(): void
    {
        $file = "Station;Kind;North;East\nA;Pond;23.1;90.1\n";
        $this->upload($file, true)->assertOk()->assertJsonPath('data.counts', null)->assertJsonPath('data.header', ['Station', 'Kind', 'North', 'East'])->assertJsonPath('data.columns.site_name', 'Station');
        $this->upload($file)->assertUnprocessable()->assertJsonValidationErrors('columns');
        $columns = ['site_name' => 'Station', 'site_type' => 'Kind', 'latitude' => 'North', 'longitude' => 'East'];
        $this->upload($file, more: ['columns' => [...$columns, 'latitude' => 'Nowhere']])->assertUnprocessable();
        $this->upload($file, more: ['columns' => $columns])->assertOk()->assertJsonPath('data.counts.imported', 1);
    }

    public function test_warnings_name_neighbours_in_the_project_and_in_the_file(): void
    {
        $this->register(['latitude' => 23.5, 'longitude' => 90.5]);
        $rows = $this->upload("site_name,site_type,latitude,longitude\nA,river,23.50001,90.5\nB,river,20,90\nC,river,20.00001,90\n", true)->json('data.rows');
        $this->assertSame([1, 0, 1], array_map(fn ($row) => count($row['warnings']), $rows));
    }

    public function test_unreadable_files(): void
    {
        foreach (["site_name,site_type,latitude,longitude\n", "site_name,site_type,latitude,longitude\n\xE9t\xE9,river,1,1\n", "site_name,site_type,latitude,longitude\n".str_repeat("A,river,1,1\n", 1001)] as $text) {
            $this->upload($text, true)->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->ask('POST', "{$this->path}/sites/import")->assertUnprocessable();
    }

    public function test_sites_of_the_browser_are_imported_once(): void
    {
        $sites = [
            ['id' => 'site-1', 'name' => 'Old river', 'projectId' => 'p1', 'sampleType' => 'Surface Water', 'lat' => '23.7', 'lng' => 90.4, 'elevation' => '', 'description' => 'Near the bridge'],
            ['id' => 'site-2', 'name' => 'Old field', 'sampleType' => 'Soil', 'lat' => 24, 'lng' => 91, 'elevation' => 12],
            ['id' => 'site-3', 'name' => 'Broken', 'lat' => 'x', 'lng' => 1], 'nonsense',
        ];
        $ask = fn (bool $preview) => $this->ask('POST', "{$this->path}/sites/import", ['sites' => $sites, 'preview' => $preview])->assertOk();
        $this->assertSame(['ready', 'ready', 'invalid', 'invalid'], array_column($ask(true)->json('data.rows'), 'result'));
        $rows = $ask(false)->json('data.rows');
        $this->assertSame(['site-1', 'imported'], [$rows[0]['id'], $rows[0]['result']]);
        $this->assertNotNull($rows[0]['site']['site_code']);
        $this->assertSame(['exists', 'exists', 'invalid', 'invalid'], array_column($ask(false)->json('data.rows'), 'result'));

        $river = SamplingSite::query()->where('site_name', 'Old river')->firstOrFail();
        $this->assertSame(['other', 'Surface Water', 'water', 'Near the bridge'], [$river->site_type->value, $river->type_description, $river->sampling_environment->value, $river->description]);
    }

    public function test_the_export_is_safe_exact_and_can_be_imported_again(): void
    {
        $this->register(['site_name' => '=HYPERLINK("http://x")', 'latitude' => '-23.7104123', 'longitude' => '-90.4', 'elevation' => -2, 'depths' => [['measured_from' => 'ground', 'min_depth' => 0, 'max_depth' => 15, 'unit' => 'cm']]]);
        $this->register(['site_name' => 'Elsewhere', 'site_type' => 'pond']);

        $csv = $this->ask('GET', '/sites/export?format=csv&site_type=river')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(',-23.7104123,-90.4000000,', $csv);
        $this->assertStringNotContainsString('Elsewhere', $csv);

        $geo = json_decode($this->ask('GET', '/sites/export?format=geojson&site_type=river')->assertOk()->streamedContent(), true);
        $this->assertSame([-90.4, -23.7104123, -2], $geo['features'][0]['geometry']['coordinates']);
        $this->assertSame('=HYPERLINK("http://x")', $geo['features'][0]['properties']['site_name']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'sites_exported']);
        $this->ask('GET', '/sites/export?format=exe')->assertUnprocessable();

        $this->assertSame(1, $this->upload($csv)->assertOk()->json('data.counts.imported'));
        $copy = SamplingSite::query()->latest('id')->first();
        $this->assertSame(['=HYPERLINK("http://x")', '-23.7104123', '0.1500'], [$copy->site_name, $copy->latitude, $copy->depths->sole()->max_depth_m]);
    }

    public function test_the_template_has_every_column(): void
    {
        $text = trim($this->ask('GET', '/sites/import-template')->assertOk()->streamedContent());
        $this->assertStringContainsString('site_name,site_type,latitude,longitude', $text);
        $this->assertCount(1, explode("\n", $text));
    }
}
