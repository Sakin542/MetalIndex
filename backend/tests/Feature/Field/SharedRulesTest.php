<?php

namespace Tests\Feature\Field;

use App\Enums\DepthReference;
use App\Enums\FieldRecordKind;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SiteDepth;
use App\Services\Field\FieldChecks;
use App\Services\Field\FieldSignatures;
use App\Support\Field\SyncRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * The phone checks and signs without a connection. These cases and this package are read by
 * the tests of the frontend too, so both sides give the same answers. After a change of what
 * the API sends: UPDATE_FIXTURES=1 vendor/bin/phpunit tests/Feature/Field/SharedRulesTest.php
 */
class SharedRulesTest extends FieldTestCase
{
    private const PACKAGE = __DIR__.'/../../Fixtures/field-package.json';

    private const NOTE = 'aaaaaaaa-aaaa-4aaa-8aaa-';

    protected ?array $requirements = ['photos' => ['site_overview', 'label', 'equipment'], 'qc' => ['field_blank' => 1]];

    protected function setUp(): void
    {
        parent::setUp();
        $limits = ['ph' => ['pH' => [5, 9]], 'temperature' => ['°C' => [0, 45]], 'conductivity' => ['µS/cm' => [5, 60000], 'mS/cm' => [0.005, 60]], 'dissolved_oxygen' => ['mg/L' => [0, 20], '%' => [0, 200]], 'redox' => ['mV' => [-500, 900]], 'turbidity' => ['NTU' => [0, 4000]]];
        foreach (['field_gps_accuracy_m' => 10, 'field_reading_limits' => $limits, 'field_second_signature' => 'required'] as $key => $value) {
            $this->setting($key, $value);
        }
        Project::query()->findOrFail($this->project->id)->forceFill(['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'name' => 'River Test'])->saveQuietly();
        foreach ([[23.7, 90.4, 'North bridge'], [23.8, 90.5, 'দক্ষিণ ঘাট']] as $i => [$latitude, $longitude, $name]) {
            $this->sites[$i]->forceFill(['latitude' => $latitude, 'longitude' => $longitude, 'site_name' => $name])->saveQuietly();
        }
        SiteDepth::query()->whereIn('sampling_site_id', array_column($this->sites, 'id'))->get()->each->delete();
        SiteDepth::query()->forceCreate(['sampling_site_id' => $this->sites[0]->id, 'min_depth' => 0, 'max_depth' => 1, 'unit' => 'm', 'min_depth_m' => 0, 'max_depth_m' => 1, 'measured_from' => DepthReference::Water]);
        $this->rule(['sample_type' => 'surface_water', 'heavy_metal_id' => null, 'containers' => ['hdpe_bottle'], 'preservation_method' => 'acidified', 'max_ph' => 2, 'max_temperature' => null, 'holding_hours' => 4320, 'source' => 'Test rule']);
        $this->by($this->manager)->add(['field_code' => 'F-PROJECT']);
        $this->work();
    }

    /** One of everything that can be in a field record. */
    private function work(): void
    {
        $this->actAs($this->researcher);
        $this->start();
        $id = fn (string $end) => self::NOTE.str_pad($end, 12, '0', STR_PAD_LEFT);
        $this->saved($this->water([
            'field_code' => 'F-VISIT', 'latitude' => 23.7001, 'longitude' => 90.4000004, 'gps_accuracy' => 12.5, 'gps_altitude' => 7.25, 'weather' => 'Rain / বৃষ্টি', 'notes' => "Two lines\nand a \"quote\"", 'team' => [$this->manager->id],
            'details' => ['water_body' => 'river', 'bank_distance_m' => 2.5], 'field_reasons' => ['poor_accuracy' => 'Under trees'], 'depth_top' => 50, 'depth_bottom' => 100, 'depth_unit' => 'cm', 'is_filtered' => true, 'filtered_where' => 'field', 'filter_pore_um' => 0.45,
            'containers' => [['ref' => $id('c1'), 'type' => 'hdpe_bottle', 'amount' => 500, 'unit' => 'mL', 'preservation_method' => 'acidified', 'preservation_chemical' => 'HNO3', 'preservation_ph' => 1.8, 'preserved_at' => '2026-06-15T09:40:00Z', 'preserved_by' => $this->researcher->id],
                ['ref' => $id('c2'), 'type' => 'glass_bottle', 'exception_reason' => 'No HDPE left']],
            'readings' => [['parameter' => 'ph', 'value' => 9.4, 'unit' => 'pH', 'instrument' => 'Meter 3'], ['parameter' => 'temperature', 'value' => 27.5, 'unit' => '°C', 'measured_at' => '2026-06-15T09:31:00Z']],
        ], $id('a1')));
        $this->saved($this->water(['qc_kind' => 'field_duplicate', 'original_sample_id' => $id('a1'), 'collection_time' => null, 'time_unknown_reason' => 'Watch stopped', 'collection_kind' => 'composite', 'composite_parts' => ['left', 'right'], 'gps_source' => 'manual', 'gps_accuracy' => null, 'gps_captured_at' => null,
            'containers' => [['ref' => $id('c3'), 'type' => 'hdpe_bottle', 'preservation_method' => 'acidified']]], $id('a2')));
        $this->saved($this->item('site', ['site_name' => 'New bend', 'site_type' => 'river', 'sampling_environment' => 'water', 'latitude' => 23.71, 'longitude' => 90.41, 'coordinate_source' => 'gps', 'coordinate_accuracy' => 4.5, 'reason' => 'Bridge closed'], $id('b1')));
        $this->saved($this->item('site_status', ['site' => "#{$this->sites[0]->id}", 'status' => 'done']));
        $this->saved($this->item('site_status', ['site' => "#{$this->sites[1]->id}", 'status' => 'skipped', 'reason' => 'বন্যা']));
        $this->saved($this->item('site_status', ['site' => $id('b1'), 'status' => 'in_progress']));
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'নদীর পানি কালো', 'mark' => 'problem', 'choices' => ['weather' => ['rain', 'wind'], 'smell' => ['sewage']], 'sample' => $id('a1')], $id('d1')));
        $this->saved($this->item('note', ['kind' => 'note', 'choices' => ['colour' => ['brown']], 'site' => $id('b1')], $id('d2')));
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'Slash / and \\ and <b>'], $id('d3')));
    }

    /** @return array<string, mixed> What $names stand for */
    private function names(): array
    {
        return ['$site0' => "#{$this->sites[0]->id}", '$site1' => "#{$this->sites[1]->id}", '$researcher' => $this->researcher->id, '$original' => self::NOTE.'0000000000a1'];
    }

    /** @param  array<string, mixed>  $body  @return list<string> */
    private function answers(array $body): array
    {
        try {
            $v = SyncRules::check(FieldRecordKind::Sample, $body);
        } catch (ValidationException $e) {
            // The phone calls a container by its name.
            $place = array_flip(array_column($body['containers'] ?? [], 'ref'));

            return collect($e->errors())->keys()->map(fn (string $key) => preg_replace_callback('/^containers\.([0-9a-f-]{36})/', fn ($m) => "containers.{$place[$m[1]]}", $key))
                ->map(fn (string $key) => preg_replace_callback('/^readings\.(\d+)\..*/', fn ($m) => "readings.{$body['readings'][(int) $m[1]]['parameter']}", $key))->unique()->map(fn (string $key) => "error invalid {$key}")->values()->all();
        }
        $v['sampling_site_id'] = (int) substr($v['sampling_site_id'], 1);
        $v['sampling_visit_id'] = $this->visitId;
        $v['original_sample_id'] = isset($v['original_sample_id']) ? $this->sampleOf($v['original_sample_id'])->id : null;
        $v['containers'] = array_map(fn (array $c) => Arr::except($c, 'ref'), $v['containers'] ?? []);
        $rows = collect(app(FieldChecks::class)->ofDraft($this->project->refresh(), null, $v));
        $errors = $rows->where('level', 'error');

        return ($errors->isEmpty() ? $rows : $errors)->map(fn (array $r) => "{$r['level']} {$r['rule']} ".($r['field'] ?? '-'))->unique()->values()->all();
    }

    public function test_every_case_of_the_rules(): void
    {
        $file = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/field-rules.json'), true, flags: JSON_THROW_ON_ERROR);
        $wrong = [];
        foreach ($file['cases'] as $case) {
            $body = array_filter([...$file['base'], ...$case['change']], fn ($v) => $v !== null);
            array_walk_recursive($body, fn (&$v) => $v = is_string($v) ? $this->names()[$v] ?? $v : $v);
            $this->fresh();
            $found = $this->answers($body);
            $expected = $case['expected'];
            sort($found);
            sort($expected);
            $found === $expected || $wrong[$case['name']] = ['expected' => $expected, 'found' => $found];
        }
        $this->assertSame([], $wrong);
    }

    public function test_the_package_of_the_shared_tests_is_what_the_api_sends(): void
    {
        $now = [
            'names' => $this->names(), 'now' => now()->utc()->toIso8601String(), 'package' => $this->package()->assertOk()->json('data'),
            'record' => app(FieldSignatures::class)->record($this->visit()),
            'problems' => array_map(fn (array $p) => Arr::only($p, ['rule', 'level', 'field', 'reason', 'sample_id', 'sampling_site_id']), app(FieldChecks::class)->of($this->visit())),
        ];
        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents(self::PACKAGE, json_encode($now, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
        }
        $saved = json_decode((string) file_get_contents(self::PACKAGE), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(self::shape($now), self::shape($saved), 'The API sends something else than the package of the shared tests. Look at it, then write it again with UPDATE_FIXTURES=1.');
        $this->assertSame(count(explode("\n", $now['record'])), count(explode("\n", $saved['record'])));
        $this->assertSame(array_column($now['problems'], 'rule'), array_column($saved['problems'], 'rule'));
    }

    /** The names of all fields. @return array<string, mixed>|string */
    private static function shape(mixed $value): array|string
    {
        if (! is_array($value)) {
            return '';
        }

        return array_map(self::shape(...), array_is_list($value) ? array_slice($value, 0, 1) : $value);
    }
}
