<?php

namespace Tests\Feature\Samples;

use App\Enums\SampleType;
use App\Models\Sample;
use App\Models\SiteDepth;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

/** The field record: ID, type, time, depth, readings and containers, and changes to them. */
class SampleRecordTest extends SampleTestCase
{
    public function test_the_server_gives_each_type_its_own_running_number(): void
    {
        $code = $this->project->project_code;
        $this->assertSame("{$code}-GW-0001", $this->add()['sample_code']);
        $this->assertSame("{$code}-GW-0002", $this->add(['sample_code' => 'MINE-1'])['sample_code']);
        $this->assertSame("{$code}-SO-0001", $this->add(['sample_type' => 'soil', 'depth_top' => 0, 'depth_bottom' => 20, 'depth_unit' => 'cm'])['sample_code']);
    }

    public function test_an_id_is_never_given_again(): void
    {
        $code = $this->project->project_code;
        $first = $this->add();
        $this->move($first, 'cancelled', 'Bottle mix-up')->assertOk();
        $planned = $this->add(['status' => 'planned', 'containers' => null]);
        $this->ask('DELETE', "/samples/{$planned['id']}")->assertOk();
        $this->assertSame("{$code}-GW-0003", $this->add()['sample_code']);
        // Correcting the type keeps the ID.
        $wrong = $this->add();
        $this->edit($wrong, ['sample_type' => 'surface_water', 'depth_top' => 1, 'depth_unit' => 'm', 'reason' => 'Taken from the pond'])->assertOk()->assertJsonPath('data.sample_code', $wrong['sample_code'])->assertJsonPath('data.sample_type', 'surface_water');
        $this->edit($first, ['sample_code' => 'X-1'])->assertOk()->assertJsonPath('data.sample_code', "{$code}-GW-0001");
    }

    public function test_the_organization_chooses_the_format_for_new_samples(): void
    {
        $old = $this->add();
        $this->org->settings()->updateOrCreate(['key' => 'sample_id_format'], ['value' => '{year}/{type}']);
        cache()->flush();
        $this->org->settings()->updateOrCreate(['key' => 'sample_id_format'], ['value' => 'S{year}.{type}{number}']);
        cache()->flush();
        $this->assertSame('S2026.GW0001', $this->add()['sample_code']);
        $this->assertSame($old['sample_code'], Sample::query()->findOrFail($old['id'])->sample_code);
    }

    public function test_saving_twice_makes_one_sample(): void
    {
        $values = $this->record(['request_key' => 'a1b2-c3']);
        $first = $this->ask('POST', "{$this->path}/samples", $values)->assertCreated()->json('data');
        $this->assertSame($first['id'], $this->ask('POST', "{$this->path}/samples", $values)->assertCreated()->json('data.id'));
        $this->assertSame(1, Sample::query()->count());
        // The key of one person says nothing to another one.
        $this->by($this->researcher)->assertNotSame($first['id'], $this->ask('POST', "{$this->path}/samples", $values)->assertCreated()->json('data.id'));
    }

    /** @return array<string, array{string, array<string, mixed>, array<string, mixed>}> type, its own fields, one of another type */
    public static function types(): array
    {
        return [
            'groundwater' => ['groundwater', ['well_type' => 'tube_well', 'well_depth_m' => 40, 'water_level_m' => 6.5, 'purged' => true, 'purge_minutes' => 10, 'lifting_device' => 'pump'], ['water_body' => 'river']],
            'surface water' => ['surface_water', ['water_body' => 'river', 'flow_condition' => 'slow', 'bank_distance_m' => 3], ['well_type' => 'dug_well']],
            'soil' => ['soil', ['layer' => 'A', 'texture' => 'clay', 'colour' => 'brown', 'moisture' => 'moist', 'land_use' => 'Rice field', 'tool' => 'auger'], ['sampler_type' => 'core']],
            'sediment' => ['sediment', ['water_depth_m' => 2, 'layer' => 'top', 'texture' => 'sand', 'sampler_type' => 'grab'], ['moisture' => 'dry']],
        ];
    }

    #[DataProvider('types')]
    public function test_each_type_has_its_own_fields(string $type, array $details, array $foreign): void
    {
        $depth = ['depth_top' => 1, 'depth_unit' => 'm'];
        $this->assertEquals($details, $this->add(['sample_type' => $type, ...$depth, 'details' => $details])['details']);
        $this->add(['sample_type' => $type, ...$depth]); // all of them are optional
        $this->ask('POST', "{$this->path}/samples", $this->record(['sample_type' => $type, ...$depth, 'details' => $foreign]))->assertUnprocessable()->assertJsonValidationErrorFor('details');
        $this->assertSame(array_keys($details), array_values(array_intersect(array_keys(SampleType::from($type)->fields()), array_keys($details))));

        $without = $this->ask('POST', "{$this->path}/samples", $this->record(['sample_type' => $type]));
        $type === 'groundwater' ? $without->assertCreated() : $without->assertUnprocessable()->assertJsonValidationErrorFor('depth_top');
        $water = $this->ask('POST', "{$this->path}/samples", $this->record(['sample_type' => $type, ...$depth, 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH']]]));
        in_array($type, ['soil', 'sediment'], true) ? $water->assertUnprocessable()->assertJsonValidationErrorFor('readings') : $water->assertCreated();
    }

    public function test_water_alone_and_types_from_before_are_refused(): void
    {
        foreach (['water', 'drinking_water', 'other', ''] as $type) {
            $this->ask('POST', "{$this->path}/samples", $this->record(['sample_type' => $type]))->assertUnprocessable()->assertJsonValidationErrorFor('sample_type');
        }
    }

    public function test_purging_needs_a_time_or_a_volume(): void
    {
        $this->ask('POST', "{$this->path}/samples", $this->record(['details' => ['purged' => true]]))->assertUnprocessable()->assertJsonValidationErrorFor('details.purge_minutes');
        $this->assertSame(['purged' => false], $this->add(['details' => ['purged' => false, 'purge_minutes' => 5]])['details']);
    }

    public function test_filtered_water_and_total_metal_stay_apart(): void
    {
        $dissolved = $this->add(['is_filtered' => true, 'filtered_where' => 'field', 'filter_pore_um' => 0.45]);
        $this->assertSame([true, 'field', 0.45], [$dissolved['is_filtered'], $dissolved['filtered_where'], $dissolved['filter_pore_um']]);
        $total = $this->add(['is_filtered' => false, 'filtered_where' => 'field']);
        $this->assertSame([false, null], [$total['is_filtered'], $total['filtered_where']]);
        $this->assertContains('is_filtered', array_column($this->add()['warnings'], 'field'));
    }

    public function test_the_time_is_kept_in_utc_with_the_zone_of_the_place(): void
    {
        $dhaka = $this->add();
        $this->assertSame(['2026-06-14T03:30:00+00:00', '09:30', 'Asia/Dhaka'], [$dhaka['collected_at'], $dhaka['collection_time'], $dhaka['collected_timezone']]);
        // Just after midnight it is still the day before in UTC.
        $night = $this->add(['collection_time' => '00:10']);
        $this->assertSame(['2026-06-14', '2026-06-13T18:10:00+00:00'], [$night['collection_date'], $night['collected_at']]);
        $this->assertSame('2026-06-14T00:00:00+00:00', $this->add(['collection_time' => '00:00', 'collected_timezone' => 'UTC'])['collected_at']);
        // Without a zone it is that of the organization.
        $this->assertSame('Asia/Dhaka', $this->add(['collected_timezone' => null])['collected_timezone']);
        $this->assertSame('2026-06-15T10:00:00+00:00', $dhaka['entered_at']);
    }

    public function test_a_future_time_is_refused_and_a_slightly_wrong_clock_is_not(): void
    {
        $now = ['collection_date' => '2026-06-15'];
        $this->add([...$now, 'collection_time' => '16:04']);
        $this->ask('POST', "{$this->path}/samples", $this->record([...$now, 'collection_time' => '16:10']))->assertUnprocessable()->assertJsonValidationErrorFor('collection_time');
        $this->ask('POST', "{$this->path}/samples", $this->record(['collection_date' => '2026-06-16', 'collection_time' => null, 'time_unknown_reason' => 'Notebook wet']))->assertUnprocessable()->assertJsonValidationErrorFor('collection_date');
        // This hour did not exist in Berlin.
        $this->ask('POST', "{$this->path}/samples", $this->record(['collection_date' => '2026-03-29', 'collection_time' => '02:30', 'collected_timezone' => 'Europe/Berlin']))->assertUnprocessable()->assertJsonValidationErrorFor('collection_time');
    }

    public function test_an_unknown_time_needs_a_reason_and_is_never_made_up(): void
    {
        $this->ask('POST', "{$this->path}/samples", $this->record(['collection_time' => null]))->assertUnprocessable()->assertJsonValidationErrorFor('collection_time');
        $sample = $this->add(['collection_time' => null, 'time_unknown_reason' => 'Not written down']);
        $this->assertSame([null, null, 'Not written down'], [$sample['collection_time'], $sample['collected_at'], $sample['time_unknown_reason']]);
    }

    public function test_a_day_outside_the_project_or_visit_is_only_a_warning(): void
    {
        $this->assertSame(['collection_date'], array_values(array_filter(array_column($this->add(['collection_date' => '2025-12-01', 'is_filtered' => true])['warnings'], 'field'))));
        $visit = $this->visits($this->approved())[0];
        $this->assertStringContainsString('2026-06-10', $this->add(['sampling_visit_id' => $visit['id'], 'is_filtered' => true])['warnings'][0]['message']);
    }

    public function test_depth_is_kept_as_typed_and_in_metres(): void
    {
        $soil = ['sample_type' => 'soil', 'depth_unit' => 'cm'];
        $layer = $this->add([...$soil, 'depth_top' => 15, 'depth_bottom' => 30]);
        $this->assertEquals([15, 30, 'cm', 0.15, 0.3, 'ground'], [$layer['depth_top'], $layer['depth_bottom'], $layer['depth_unit'], $layer['depth_top_m'], $layer['depth_bottom_m'], $layer['depth_reference']]);
        $this->assertNull($this->add([...$soil, 'depth_top' => 10])['depth_bottom']);
        $this->ask('POST', "{$this->path}/samples", $this->record([...$soil, 'depth_top' => 30, 'depth_bottom' => 15]))->assertUnprocessable()->assertJsonValidationErrorFor('depth_bottom');
        $this->ask('POST', "{$this->path}/samples", $this->record([...$soil, 'depth_top' => 5, 'depth_reference' => 'water']))->assertUnprocessable()->assertJsonValidationErrorFor('depth_reference');
        $this->ask('POST', "{$this->path}/samples", $this->record(['sample_type' => 'soil', 'depth_top' => 5]))->assertUnprocessable()->assertJsonValidationErrorFor('depth_unit');
        $this->assertSame('bed', $this->add(['sample_type' => 'sediment', 'depth_top' => 0, 'depth_unit' => 'cm'])['depth_reference']);
        $this->assertSame('water', $this->add(['sample_type' => 'surface_water', 'depth_top' => 0.5, 'depth_unit' => 'm'])['depth_reference']);
        // Two depths of one place and day are two samples of one profile.
        $deep = $this->add([...$soil, 'depth_top' => 30, 'depth_bottom' => 60]);
        $this->assertSame([10.0, 15.0, 30.0], array_map(fn (array $s) => round($s['depth_top_m'] * 100, 1), $deep['profile']));
    }

    public function test_another_depth_than_planned_is_a_warning_and_never_filled_in(): void
    {
        SiteDepth::query()->create(['sampling_site_id' => $this->place->id, 'min_depth_m' => 0, 'max_depth_m' => 0.15, 'min_depth' => 0, 'max_depth' => 15, 'unit' => 'cm', 'measured_from' => 'ground']);
        $soil = ['sample_type' => 'soil', 'depth_unit' => 'cm'];
        $this->assertSame([], $this->add([...$soil, 'depth_top' => 0, 'depth_bottom' => 15])['warnings']);
        $this->assertSame(['depth_top'], array_column($this->add([...$soil, 'depth_top' => 15, 'depth_bottom' => 30])['warnings'], 'field'));
        $this->assertNull($this->add(['sample_type' => 'soil', 'status' => 'planned', 'containers' => null, 'collection_date' => null, 'collection_time' => null])['depth_top']);
    }

    public function test_a_place_far_from_the_site_warns_and_moves_nothing(): void
    {
        $near = $this->add(['latitude' => 23.7501, 'longitude' => 90.35, 'gps_accuracy' => 5, 'is_filtered' => true]);
        $this->assertSame([11, []], [$near['site_distance_m'], $near['warnings']]);
        $far = $this->add(['latitude' => 23.76, 'longitude' => 90.35, 'is_filtered' => true]);
        $this->assertSame([1112, ['latitude']], [$far['site_distance_m'], array_column($far['warnings'], 'field')]);
        $this->org->settings()->updateOrCreate(['key' => 'sample_gps_warning_m'], ['value' => 5000]);
        cache()->flush();
        $this->assertSame([], $this->add(['latitude' => 23.76, 'longitude' => 90.35, 'is_filtered' => true])['warnings']);
        $this->assertEquals(23.75, $this->place->refresh()->latitude);
    }

    public function test_impossible_readings_are_refused_and_unlikely_ones_warned(): void
    {
        $with = fn (float $value, string $parameter = 'ph', string $unit = 'pH') => $this->record(['is_filtered' => false, 'readings' => [['parameter' => $parameter, 'value' => $value, 'unit' => $unit, 'instrument' => 'Meter 3', 'measured_at' => '2026-06-14T09:31:00+06:00']]]);
        $ok = $this->ask('POST', "{$this->path}/samples", $with(7.1))->assertCreated()->json('data');
        $this->assertEquals([['parameter' => 'ph', 'value' => 7.1, 'unit' => 'pH', 'instrument' => 'Meter 3', 'measured_at' => '2026-06-14T03:31:00+00:00']], $ok['readings']);
        $this->assertSame([], $ok['warnings']);
        $this->assertSame(['readings.0.value'], array_column($this->ask('POST', "{$this->path}/samples", $with(2.5))->assertCreated()->json('data.warnings'), 'field'));
        $this->ask('POST', "{$this->path}/samples", $with(15))->assertUnprocessable()->assertJsonValidationErrorFor('readings.0.value');
        $this->ask('POST', "{$this->path}/samples", $with(20, 'temperature', 'pH'))->assertUnprocessable()->assertJsonValidationErrorFor('readings.0.unit');

        $this->ask('PUT', "/samples/{$ok['id']}/readings", ['readings' => [], 'version' => $ok['version']])->assertOk()->assertJsonPath('data.readings', [])->assertJsonPath('data.version', $ok['version'] + 1);
        $this->ask('PUT', "/samples/{$ok['id']}/readings", ['readings' => [], 'version' => $ok['version']])->assertConflict();
    }

    public function test_a_duplicate_needs_its_original_and_a_blank_no_depth(): void
    {
        $original = $this->add();
        $this->ask('POST', "{$this->path}/samples", $this->record(['qc_kind' => 'field_duplicate']))->assertUnprocessable()->assertJsonValidationErrorFor('original_sample_id');
        $this->ask('POST', "{$this->path}/samples", $this->record(['qc_kind' => 'field_duplicate', 'original_sample_id' => $original['id'], 'sample_type' => 'soil', 'depth_top' => 1, 'depth_unit' => 'cm']))->assertUnprocessable()->assertJsonValidationErrorFor('original_sample_id');
        $duplicate = $this->add(['qc_kind' => 'field_duplicate', 'original_sample_id' => $original['id']]);
        $this->assertSame([[$original['id'], 'original']], array_map(fn (array $r) => [$r['id'], $r['relation']], $duplicate['related']));
        $this->ask('GET', "/samples/{$original['id']}")->assertJsonPath('data.related.0.relation', 'duplicate');
        $this->add(['sample_type' => 'surface_water', 'qc_kind' => 'field_blank']);
    }

    public function test_a_composite_sample_says_what_it_is_made_of(): void
    {
        $this->ask('POST', "{$this->path}/samples", $this->record(['collection_kind' => 'composite']))->assertUnprocessable()->assertJsonValidationErrorFor('composite_count');
        $this->assertSame(5, $this->add(['collection_kind' => 'composite', 'composite_count' => 5])['composite_count']);
        $this->assertSame(['North', 'South'], $this->add(['collection_kind' => 'composite', 'composite_parts' => ['North', 'South']])['composite_parts']);
    }

    public function test_the_check_warns_about_a_used_bottle_number_and_saves_nothing(): void
    {
        $first = $this->add(['field_code' => 'B-7', 'is_filtered' => true]);
        $this->ask('POST', "{$this->path}/samples/check", $this->record(['field_code' => 'B-7', 'is_filtered' => true]))->assertOk()
            ->assertJsonPath('data.warnings.0.field', 'field_code')->assertJsonPath('data.warnings.0.message', "The field ID B-7 is already used by {$first['sample_code']}.");
        $this->ask('POST', "{$this->path}/samples/check", $this->record(['field_code' => 'B-7', 'is_filtered' => true, 'sample_id' => $first['id']]))->assertOk()->assertJsonPath('data.warnings', []);
        $this->ask('POST', "{$this->path}/samples/check", $this->record(['collection_date' => '2026-07-01']))->assertOk()->assertJsonStructure(['data' => ['errors' => ['collection_time']]]);
        $this->assertSame(1, Sample::query()->count());
    }

    public function test_changes_after_the_collection_need_a_reason_and_keep_the_old_value(): void
    {
        $sample = $this->add();
        $this->edit($sample, ['weather' => 'Sunny'])->assertOk();
        $this->edit($sample, ['collection_time' => '10:00'])->assertUnprocessable()->assertJsonValidationErrorFor('reason');
        $saved = $this->edit($sample, ['collection_time' => '10:00', 'reason' => 'Clock was wrong'])->assertOk()->json('data');
        $this->assertSame('2026-06-14T04:00:00+00:00', $saved['collected_at']);
        $line = $this->ask('GET', "/samples/{$sample['id']}/history")->assertOk()->json('data.0');
        $this->assertSame('Clock was wrong', $line['reason']);
        $this->assertStringContainsString('09:30', json_encode($line['old_values'] ?? $line));
        // What a collected sample needs cannot be taken away.
        $this->edit($sample, ['collected_by' => null])->assertUnprocessable()->assertJsonValidationErrorFor('collected_by');
        // A plan can change freely.
        $this->edit($this->add(['status' => 'planned']), ['collection_time' => '08:00'])->assertOk();
    }

    public function test_an_old_version_cannot_overwrite_a_newer_one(): void
    {
        $sample = $this->add();
        $this->edit($sample, ['weather' => 'Rain'])->assertOk()->assertJsonPath('data.version', 2);
        $this->edit($sample, ['weather' => 'Sun', 'version' => 1])->assertConflict();
        $this->assertSame('Rain', Sample::query()->findOrFail($sample['id'])->weather);
        $this->ask('PUT', "/samples/{$sample['id']}", ['weather' => 'Sun'])->assertUnprocessable()->assertJsonValidationErrorFor('version');
    }

    public function test_another_type_says_which_fields_are_lost(): void
    {
        $sample = $this->add(['details' => ['well_type' => 'dug_well'], 'is_filtered' => true, 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH']]]);
        $soil = ['sample_type' => 'soil', 'depth_top' => 5, 'depth_unit' => 'cm', 'reason' => 'Wrong type chosen'];
        $this->edit($sample, $soil)->assertConflict()->assertJsonPath('code', 'details_removed')->assertJsonPath('data.fields', ['well_type', 'is_filtered', 'readings']);
        $new = $this->edit($sample, [...$soil, 'confirm_details' => true])->assertOk()->json('data');
        $this->assertSame([[], null, []], [$new['details'], $new['is_filtered'], $new['readings']]);
    }

    public function test_after_results_only_a_manager_corrects_and_the_results_are_reviewed_again(): void
    {
        $sample = $this->add();
        $this->results(Sample::query()->findOrFail($sample['id']), ['As' => 0.02]);
        $result = Sample::query()->findOrFail($sample['id'])->measurements()->firstOrFail();
        $this->by($this->researcher)->edit($sample, ['collection_time' => '10:00', 'reason' => 'x'])->assertForbidden()->assertJsonPath('code', 'results_exist');
        $this->by($this->manager)->edit($sample, ['sample_type' => 'surface_water', 'depth_top' => 1, 'depth_unit' => 'm', 'reason' => 'x'])->assertConflict()->assertJsonPath('code', 'results_exist');
        $this->assertNull($result->refresh()->needs_review_since);
        $this->edit($sample, ['collection_time' => '10:00', 'reason' => 'Field book says 10:00'])->assertOk();
        $this->assertStringContainsString('Field book says 10:00', $result->refresh()->needs_review_reason);
    }

    public function test_containers_belong_to_the_sample_and_their_preservation_needs_a_reason(): void
    {
        $sample = $this->add();
        $this->assertSame([1], array_column($sample['containers'], 'number'));
        $more = $this->ask('POST', "/samples/{$sample['id']}/containers", ['type' => 'glass_bottle', 'amount' => 1, 'unit' => 'L', 'purpose' => 'Mercury', 'version' => $sample['version']])->assertCreated()->json('data');
        $this->assertSame([[1, 2], $sample['version'] + 1], [array_column($more['containers'], 'number'), $more['version']]);
        [$first, $second] = $more['containers'];
        $this->ask('PUT', "/samples/{$sample['id']}/containers/{$second['id']}", ['storage_place' => 'Fridge 2', 'version' => $more['version']])->assertOk()->assertJsonPath('data.containers.1.storage_place', 'Fridge 2');
        $this->ask('PUT', "/samples/{$sample['id']}/containers/{$second['id']}", ['preservation_method' => 'cooled', 'version' => $more['version'] + 1])->assertUnprocessable()->assertJsonValidationErrorFor('reason');
        $this->ask('DELETE', "/samples/{$sample['id']}/containers/{$first['id']}", ['reason' => 'Broken', 'version' => $more['version'] + 1])->assertOk();
        $this->ask('DELETE', "/samples/{$sample['id']}/containers/{$second['id']}", ['reason' => 'Broken', 'version' => $more['version'] + 2])->assertConflict();
        // Not through another sample.
        $other = $this->add();
        $this->ask('PUT', "/samples/{$other['id']}/containers/{$second['id']}", ['purpose' => 'x', 'version' => 1])->assertNotFound();
    }

    public function test_only_an_empty_plan_can_be_deleted(): void
    {
        $this->ask('DELETE', '/samples/'.$this->add()['id'])->assertConflict();
        $plan = $this->add(['status' => 'planned', 'containers' => null]);
        $this->by($this->researcher)->ask('DELETE', "/samples/{$plan['id']}")->assertForbidden();
        $this->by($this->manager)->ask('DELETE', "/samples/{$plan['id']}")->assertOk();
        $this->ask('GET', "/samples/{$plan['id']}")->assertNotFound();
        $this->ask('DELETE', '/samples/'.$this->add(['status' => 'planned'])['id'])->assertConflict(); // it has a container
    }

    public function test_photos_are_checked_private_and_without_their_place(): void
    {
        Storage::fake('local');
        $sample = $this->add();
        $this->ask('POST', "/samples/{$sample['id']}/photos", ['photo' => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')])->assertUnprocessable();
        $photo = $this->ask('POST', "/samples/{$sample['id']}/photos", ['photo' => UploadedFile::fake()->image('well.jpg', 300, 200), 'description' => 'The well'])->assertCreated()->json('data');
        $this->ask('GET', "/samples/{$sample['id']}/photos")->assertOk()->assertJsonCount(1, 'data');
        $url = self::API."/samples/{$sample['id']}/photos/{$photo['id']}/image";
        $headers = ['X-Organization-Id' => $this->org->id];
        $this->get($url, $headers)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $other = $this->add();
        $this->ask('GET', "/samples/{$other['id']}/photos/{$photo['id']}/image")->assertNotFound();
        $this->by($this->newcomer())->ask('GET', "/samples/{$sample['id']}/photos/{$photo['id']}/image")->assertNotFound();
        $this->by($this->manager)->ask('DELETE', "/samples/{$sample['id']}/photos/{$photo['id']}", ['reason' => 'Blurred'])->assertOk();
        $this->ask('GET', "/samples/{$sample['id']}/photos")->assertJsonCount(0, 'data');
    }
}
