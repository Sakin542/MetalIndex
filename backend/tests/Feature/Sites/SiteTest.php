<?php

namespace Tests\Feature\Sites;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\SamplingSite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class SiteTest extends SiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->project->update(['project_code' => 'MI-2026-001']);
        $this->actAs($this->researcher);
    }

    /** A square in the west of Bangladesh. */
    private function studyArea(): void
    {
        ProjectStudyArea::query()->where('project_id', $this->project->id)->firstOrFail()
            ->update(['boundary' => ['type' => 'Polygon', 'coordinates' => [[[88, 23], [90, 23], [90, 24], [88, 24], [88, 23]]]]]);
    }

    /** @return list<string> */
    private function warnings(string $latitude, string $longitude, ?int $except = null): array
    {
        return array_column($this->ask('GET', "{$this->path}/sites/check?".http_build_query(['latitude' => $latitude, 'longitude' => $longitude, 'except' => $except]))->assertOk()->json('data.warnings'), 'code');
    }

    public function test_a_site_is_saved_with_everything_that_was_typed(): void
    {
        $site = $this->register([
            'latitude' => '23°42\'37.4843"N', 'longitude' => '90.40744237', 'field_code' => 'HZ 1', 'purpose' => 'downstream', 'site_status' => 'planned', 'elevation' => 8.4,
            'details' => ['water_name' => 'Buriganga', 'flow_direction' => 'south_east', 'distance_from_source_km' => null], 'access_directions' => 'Behind the mosque', 'land_use' => 'Tanneries',
            'coordinate_source' => 'gps', 'coordinate_accuracy' => 3.2, 'coordinates_captured_at' => '2026-05-01T10:00:00+06:00', 'division' => 'Dhaka', 'district' => 'Dhaka', 'postal_code' => '1209',
            'depths' => [['measured_from' => 'water', 'min_depth' => 0, 'max_depth' => 50, 'unit' => 'cm'], ['measured_from' => 'bed', 'min_depth' => 0, 'max_depth' => 0.15, 'unit' => 'm']],
        ]);

        $this->assertSame('MI-2026-001-S001', $site['site_code']);
        $this->assertSame([23.7104123, 90.4074424], [$site['latitude'], $site['longitude']]);
        $this->assertSame(['water', 'planned', 'BD', ['water_name' => 'Buriganga', 'flow_direction' => 'south_east']], [$site['sampling_environment'], $site['site_status'], $site['country'], $site['details']]);
        $this->assertSame('2026-05-01T04:00:00+00:00', Carbon::parse($site['coordinates_captured_at'])->utc()->toIso8601String());
        $this->assertEquals([['bed', 0.15, 'm', 0.15], ['water', 50, 'cm', 0.5]], array_map(fn ($d) => [$d['measured_from'], $d['max_depth'], $d['unit'], $d['max_depth_m']], $site['depths']));
        $this->assertSame($this->researcher->name, $site['created_by']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'sites', 'action' => 'site_registered', 'subject_id' => $site['id'], 'user_id' => $this->researcher->id]);
        $this->ask('GET', "/sites/{$site['id']}")->assertOk()->assertJsonPath('data.access_directions', 'Behind the mosque')->assertJsonPath('data.can.update', true);
    }

    public function test_coordinates_are_kept_exactly(): void
    {
        foreach (['-89.9999999' => '-179.9999999', '0.0000001' => '100.1234567', '90' => '180'] as $latitude => $longitude) {
            $id = $this->register(['latitude' => (string) $latitude, 'longitude' => $longitude])['id'];
            $row = DB::table('sampling_sites')->where('id', $id)->first();
            $this->assertEqualsWithDelta((float) $latitude, (float) $row->latitude, 1e-9);
            $this->assertEqualsWithDelta((float) $longitude, (float) $row->longitude, 1e-9);
        }
    }

    public static function wrongValues(): array
    {
        return [
            'no name' => [['site_name' => ' '], 'site_name'], 'no type' => [['site_type' => null], 'site_type'], 'old type' => [['site_type' => 'reservoir'], 'site_type'],
            'other without a description' => [['site_type' => 'other'], 'type_description'], 'no latitude' => [['latitude' => ''], 'latitude'],
            'latitude 90.0000001' => [['latitude' => '90.0000001'], 'latitude'], 'latitude -91' => [['latitude' => '-91'], 'latitude'],
            'longitude 180.0000001' => [['longitude' => '180.0000001'], 'longitude'], 'longitude -181' => [['longitude' => '-181'], 'longitude'], 'wrong letter' => [['latitude' => '23°42\'E'], 'latitude'], 'words' => [['longitude' => 'east'], 'longitude'],
            '0, 0' => [['latitude' => 0, 'longitude' => 0], 'confirm_zero'], 'field of another type' => [['details' => ['well_use' => 'drinking']], 'details'], 'field for a type without any' => [['site_type' => 'lake', 'details' => ['crop' => 'rice']], 'details'],
            'unknown direction' => [['details' => ['flow_direction' => 'up']], 'details.flow_direction'], 'archived from the start' => [['site_status' => 'archived'], 'site_status'], 'country in words' => [['country' => 'Bangladesh'], 'country'],
            'negative depth' => [['depths' => [['measured_from' => 'ground', 'min_depth' => -1, 'max_depth' => 5, 'unit' => 'cm']]], 'depths.0.min_depth'],
            'upside down' => [['depths' => [['measured_from' => 'ground', 'min_depth' => 30, 'max_depth' => 5, 'unit' => 'cm']]], 'depths.0.min_depth'],
            'no unit' => [['depths' => [['measured_from' => 'ground', 'min_depth' => 0, 'max_depth' => 5]]], 'depths.0.unit'],
            'overlap in two units' => [['depths' => [['measured_from' => 'ground', 'min_depth' => 0, 'max_depth' => 20, 'unit' => 'cm'], ['measured_from' => 'ground', 'min_depth' => 0.1, 'max_depth' => 0.3, 'unit' => 'm']]], 'depths.1.min_depth'],
        ];
    }

    #[DataProvider('wrongValues')]
    public function test_wrong_values_are_refused(array $values, string $field): void
    {
        $this->ask('POST', "{$this->path}/sites", [...self::SITE, ...$values])->assertUnprocessable()->assertJsonValidationErrors([$field]);
        $this->assertDatabaseCount('sampling_sites', 0);
        $this->assertSame(0, $this->project->refresh()->last_site_number);
    }

    public function test_zero_zero_is_saved_after_a_confirmation(): void
    {
        $this->assertSame(['zero'], array_column($this->register(['latitude' => 0, 'longitude' => 0, 'confirm_zero' => true])['warnings'], 'code'));
    }

    public function test_an_id_is_never_given_twice_and_never_changes(): void
    {
        $first = $this->register();
        $second = $this->register(['latitude' => 24]);
        $this->assertSame(['MI-2026-001-S001', 'MI-2026-001-S002'], [$first['site_code'], $second['site_code']]);

        $this->actAs($this->manager);
        $this->ask('DELETE', "/sites/{$second['id']}", ['code' => $second['site_code']])->assertOk();
        $this->ask('POST', "/sites/{$first['id']}/archive")->assertOk();
        $this->assertSame('MI-2026-001-S003', $this->register(['latitude' => 25])['site_code']);

        $this->ask('POST', "/sites/{$first['id']}/restore")->assertOk();
        $this->ask('PUT', "/sites/{$first['id']}", ['site_code' => 'MINE', 'version' => $this->versionOf($first['id'])])->assertOk()->assertJsonPath('data.site_code', 'MI-2026-001-S001');
        // Registering a site is no change to the project that an open form would have to know about.
        $this->assertSame($this->version(), Project::query()->find($this->project->id)->version);
    }

    public function test_a_code_that_another_project_already_uses_is_skipped(): void
    {
        SamplingSite::factory()->create(['site_code' => 'MI-2026-001-S001']);
        $this->assertSame('MI-2026-001-S002', $this->register()['site_code']);
    }

    public function test_warnings_about_the_place(): void
    {
        $this->assertSame([], $this->warnings('1', '1')); // no boundary, no other site
        $this->studyArea();
        $this->assertSame([], $this->warnings('23.5', '89.5'));
        $this->assertSame(['outside_area'], $this->warnings('25', '89.5'));
        $this->assertSame(['outside_area', 'swapped'], $this->warnings('89°30\'N', '23.5'));
        $this->assertSame(['zero', 'outside_area'], $this->warnings('0', '0'));

        $id = $this->register(['latitude' => '23.5', 'longitude' => '89.5'])['id'];
        $this->assertSame(['nearby'], $this->warnings('23.50008', '89.5')); // 8.9 m
        $this->assertSame([], $this->warnings('23.5001', '89.5')); // 11.1 m
        $this->assertSame([], $this->warnings('23.5', '89.5', $id));
        // Saved all the same: nothing is changed for the person.
        $saved = $this->register(['latitude' => '89.5', 'longitude' => '23.5']);
        $this->assertSame([89.5, 23.5, ['outside_area', 'swapped']], [$saved['latitude'], $saved['longitude'], array_column($saved['warnings'], 'code')]);
        // Too large for a latitude: refused, with the same hint.
        $this->assertStringContainsString('wrong way round', $this->ask('POST', "{$this->path}/sites", [...self::SITE, 'latitude' => '90.4', 'longitude' => '23.7'])->assertUnprocessable()->json('errors.latitude.0'));
        $this->ask('GET', "{$this->path}/sites/check?latitude=95&longitude=x")->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_an_archived_site_is_not_a_neighbour(): void
    {
        $id = $this->register()['id'];
        SamplingSite::query()->find($id)->forceFill(['site_status' => 'archived'])->save();
        $this->assertSame([], $this->warnings(self::SITE['latitude'], self::SITE['longitude']));
    }

    public function test_changing_coordinates_needs_a_reason_once_there_are_samples(): void
    {
        $site = $this->register(['coordinate_source' => 'map']);
        $change = fn (array $values) => $this->ask('PUT', "/sites/{$site['id']}", ['version' => $this->versionOf($site['id']), ...$values]);
        $change(['latitude' => '23.7105000'])->assertOk();
        $this->sample(['sampling_site_id' => $site['id']])->delete(); // an archived sample counts too

        $change(['latitude' => '23.7200000'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $change(['site_name' => 'New name', 'latitude' => '23.7105'])->assertOk(); // the same place
        $change(['latitude' => '23.7200000', 'coordinate_source' => 'gps', 'land_use' => 'Farm', 'reason' => 'Measured again'])->assertOk()->assertJsonPath('data.latitude', 23.72);

        $moved = ActivityLog::query()->where('action', 'site_moved')->latest('id')->first();
        $this->assertSame('Measured again', $moved->reason);
        $this->assertEquals(['latitude' => '23.7105000', 'coordinate_source' => 'map'], $moved->old_values);
        $this->assertEquals(['latitude' => '23.7200000', 'coordinate_source' => 'gps'], $moved->new_values);
        $history = $this->ask('GET', "/sites/{$site['id']}/history")->assertOk()->json('data');
        $this->assertSame(['site_updated', 'site_moved', 'site_updated', 'site_moved', 'site_registered'], array_column($history, 'action'));
    }

    public function test_an_older_form_does_not_overwrite_a_newer_change(): void
    {
        $id = $this->register()['id'];
        $this->ask('PUT', "/sites/{$id}", ['version' => 1, 'site_name' => 'First'])->assertOk()->assertJsonPath('data.version', 2);
        $this->ask('PUT', "/sites/{$id}", ['version' => 1, 'site_name' => 'Second'])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->ask('PUT', "/sites/{$id}/depths", ['version' => 2, 'depths' => [['measured_from' => 'ground', 'min_depth' => 0, 'max_depth' => 15, 'unit' => 'cm']]])->assertOk()->assertJsonPath('data.version', 3);
        // Nothing changed: no entry, no new version.
        $count = ActivityLog::query()->count();
        $this->ask('PUT', "/sites/{$id}", ['version' => 3, 'site_name' => 'First', 'depths' => [['measured_from' => 'ground', 'min_depth' => '0', 'max_depth' => '15.0', 'unit' => 'cm']]])->assertOk()->assertJsonPath('data.version', 3);
        $this->assertSame($count, ActivityLog::query()->count());
        $this->ask('GET', "/sites/{$id}/depths")->assertOk()->assertJsonPath('data.0.max_depth_m', 0.15)->assertJsonPath('meta.version', 3);
    }

    public function test_a_new_type_asks_before_it_drops_fields(): void
    {
        $id = $this->register(['details' => ['water_name' => 'Buriganga', 'flow_direction' => 'south']])['id'];
        $this->ask('PUT', "/sites/{$id}", ['version' => 1, 'site_type' => 'canal'])->assertOk()->assertJsonPath('data.details.water_name', 'Buriganga');
        $this->ask('PUT', "/sites/{$id}", ['version' => 2, 'site_type' => 'tube_well', 'details' => ['well_use' => 'drinking']])
            ->assertConflict()->assertJsonPath('code', 'details_removed')->assertJsonPath('data.fields', ['water_name', 'flow_direction']);
        $this->ask('PUT', "/sites/{$id}", ['version' => 2, 'site_type' => 'tube_well', 'details' => ['well_use' => 'drinking'], 'confirm_details' => true])
            ->assertOk()->assertJsonPath('data.details', ['well_use' => 'drinking']);
        $this->ask('PUT', "/sites/{$id}", ['version' => 3, 'site_type' => 'riverbed', 'details' => [], 'confirm_details' => true])->assertOk()->assertJsonPath('data.sampling_environment', 'sediment');
        $this->ask('PUT', "/sites/{$id}", ['version' => 4, 'site_type' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('type_description');
    }

    public function test_archive_restore_and_delete(): void
    {
        $empty = $this->register();
        $used = $this->register(['latitude' => 24, 'site_status' => 'planned']);
        $this->sample(['sampling_site_id' => $used['id']]);
        $this->actAs($this->manager);

        $this->ask('POST', "/sites/{$used['id']}/archive", ['reason' => 'Flooded'])->assertOk()->assertJsonPath('data.site_status', 'archived')->assertJsonPath('data.can.restore', true)->assertJsonPath('data.can.update', false);
        $this->ask('POST', "/sites/{$used['id']}/archive")->assertConflict();
        $this->ask('PUT', "/sites/{$used['id']}", ['version' => 2, 'site_name' => 'x'])->assertConflict();
        $this->ask('GET', '/sites')->assertJsonCount(1, 'data');
        $this->ask('GET', '/sites?site_status=archived')->assertJsonPath('data.0.id', $used['id']);
        $this->ask('GET', '/research/summary')->assertJsonPath('data.sampling_sites', 1);
        $this->ask('GET', "{$this->path}/progress")->assertJsonPath('data.sites', 1);
        $this->ask('POST', "/sites/{$used['id']}/restore")->assertOk()->assertJsonPath('data.site_status', 'planned');
        $this->ask('POST', "/sites/{$used['id']}/restore")->assertConflict();

        $this->ask('DELETE', "/sites/{$used['id']}", ['code' => $used['site_code']])->assertConflict();
        $this->ask('DELETE', "/sites/{$empty['id']}", ['code' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->ask('DELETE', "/sites/{$empty['id']}", ['code' => $empty['site_code']])->assertOk();
        $this->assertDatabaseMissing('sampling_sites', ['id' => $empty['id']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'site_deleted', 'subject_type' => 'project', 'subject_id' => $this->project->id]);
    }

    public function test_the_list_is_filtered_sorted_and_paged(): void
    {
        $this->register(['site_name' => 'Alpha', 'district' => 'Dhaka', 'purpose' => 'upstream']);
        $this->register(['site_name' => 'Beta', 'latitude' => 24, 'site_type' => 'landfill', 'field_code' => 'FC-9', 'village' => 'Char Dhaka', 'site_status' => 'inactive']);
        $this->register(['site_name' => 'Gamma', 'latitude' => 25, 'district' => 'Khulna']);
        SamplingSite::query()->where('site_name', 'Gamma')->update(['created_at' => '2026-01-15 23:30:00']);
        $names = fn (string $query) => array_column($this->ask('GET', "/sites?{$query}")->assertOk()->json('data'), 'site_name');

        $this->assertSame(['Gamma', 'Beta', 'Alpha'], $names(''));
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $names('sort=site_name'));
        $this->assertSame(['Beta'], $names('search=fc-9'));
        $this->assertSame(['Gamma'], $names('search=S003'));
        $this->assertSame(['Beta', 'Alpha'], $names('area=dhaka'));
        $this->assertSame(['Beta'], $names('site_type=landfill'));
        $this->assertSame(['Alpha'], $names('purpose=upstream'));
        $this->assertSame(['Beta'], $names('site_status=inactive'));
        $this->assertSame(['Gamma'], $names('from=2026-01-15&to=2026-01-15'));
        $this->ask('GET', '/sites?per_page=2&page=2&sort=site_name')->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.site_name', 'Gamma')->assertJsonPath('meta.can_create', true);
        $this->ask('GET', '/sites/points?area=dhaka')->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.latitude', 24);
        $this->ask('GET', '/sites?sort=organization_id')->assertUnprocessable();
    }

    public function test_a_longer_list_needs_no_more_queries(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ask('GET', '/sites?per_page=50')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->register();
        $one = $count();
        for ($i = 0; $i < 8; $i++) {
            $this->register(['latitude' => 10 + $i]);
        }
        $this->assertSame($one, $count());
    }
}
