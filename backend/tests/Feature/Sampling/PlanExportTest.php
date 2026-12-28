<?php

namespace Tests\Feature\Sampling;

use App\Models\ActivityLog;

class PlanExportTest extends SamplingTestCase
{
    private function file(int $plan, string $format): string
    {
        return $this->ask('GET', "/sampling-plans/{$plan}/export?format={$format}")->assertOk()->streamedContent();
    }

    public function test_points_as_csv_geojson_and_gpx(): void
    {
        // South and west of zero: the minus of a coordinate is no formula.
        $area = ['type' => 'Polygon', 'coordinates' => [[[-60.1, -3.1], [-60, -3.1], [-60, -3], [-60.1, -3], [-60.1, -3.1]]]];
        $id = $this->plan(['area' => $area, 'settings' => ['count' => 3, 'seed' => 1]])['id'];
        $this->generate($id)->assertOk();
        $points = $this->points($id);
        $this->ask('POST', "/sampling-plans/{$id}/points/decide", ['action' => 'reject', 'points' => [$points[0]['id']], 'reason' => '=HYPERLINK("x") & <b>'])->assertOk();

        $rows = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim(substr($this->file($id, 'csv'), 3))));
        $this->assertSame(['label', 'latitude', 'longitude', 'status'], array_slice($rows[0], 0, 4));
        $this->assertSame(['P001', number_format($points[0]['latitude'], 7, '.', ''), number_format($points[0]['longitude'], 7, '.', ''), 'rejected'], array_slice($rows[1], 0, 4));
        $this->assertStringStartsWith('-', $rows[1][1]);
        $this->assertSame("'=HYPERLINK(\"x\") & <b>", $rows[1][7]);

        $features = json_decode($this->file($id, 'geojson'), true)['features'];
        $this->assertCount(3, $features);
        $this->assertSame([$points[1]['longitude'], $points[1]['latitude']], $features[1]['geometry']['coordinates']);

        $gpx = simplexml_load_string($this->file($id, 'gpx'));
        $this->assertCount(2, $gpx->wpt); // not the rejected one
        $this->assertSame([$points[1]['label'], $points[1]['latitude']], [(string) $gpx->wpt[0]->name, (float) $gpx->wpt[0]['lat']]);
        $this->ask('GET', "/sampling-plans/{$id}/export?format=pdf")->assertUnprocessable();
        $this->assertSame(3, ActivityLog::query()->where('action', 'plan_exported')->count());
    }

    public function test_visits_as_icalendar(): void
    {
        $id = $this->approved(['name' => 'Soil, east; north']);
        $visit = $this->visits($id, ['members' => [$this->researcher->id], 'leader_id' => $this->researcher->id, 'notes' => "Gate code\nBEGIN:VEVENT ".str_repeat('ü', 80)])[0];
        $this->ask('PUT', "/sampling-plans/{$id}/visits/{$visit['id']}/status", ['version' => 1, 'status' => 'cancelled', 'reason' => 'Flood'])->assertOk();
        $file = $this->file($id, 'ics');
        foreach (explode("\r\n", $file) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $file = str_replace("\r\n ", '', $file);
        // The end is the first day after the visit.
        foreach (["DTSTART;VALUE=DATE:20260610\r\n", "DTEND;VALUE=DATE:20260612\r\n", 'SUMMARY:Sampling: Soil\, east\; north', 'STATUS:CANCELLED', "UID:sampling-visit-{$visit['id']}@metalindex", 'Gate code\nBEGIN:VEVENT', '(leader)'] as $part) {
            $this->assertStringContainsString($part, $file);
        }
        $this->assertSame(1, substr_count($file, "\r\nBEGIN:VEVENT\r\n"));
        $this->actAs($this->viewer);
        $this->assertStringNotContainsString('Gate code', $this->file($id, 'ics'));
    }

    public function test_the_method_summary_and_the_field_sheet_use_the_saved_values(): void
    {
        $id = $this->plan(['settings' => ['count' => 10, 'seed' => 4242, 'min_distance' => 200], 'target_density' => 0.5, 'target_density_source' => 'Pilot study 2025', 'assumptions' => 'Flat land'])['id'];
        $this->ask('PUT', "/sampling-plans/{$id}/exclusions", ['version' => 1, 'zones' => [['name' => 'Airport', 'reason' => 'restricted', 'geometry' => self::box(0.4, 0.4, 0.5, 0.5)]]])->assertOk();
        $this->generate($id)->assertOk();
        $points = $this->points($id);
        $this->ask('PUT', "/sampling-plans/{$id}/points/{$points[0]['id']}", ['latitude' => 23.71, 'longitude' => 90.31, 'reason' => 'Fenced off'])->assertOk();
        $this->ask('POST', "/sampling-plans/{$id}/points/decide", ['action' => 'reject', 'points' => [$points[1]['id']], 'reason' => 'In a pond'])->assertOk();
        $this->ask('POST', "/sampling-plans/{$id}/points/decide", ['action' => 'accept'])->assertOk();
        $this->approve($id)->assertOk();
        $this->visits($id);

        $text = $this->file($id, 'txt');
        foreach (['9 sampling points', 'Airport (restricted)', 'random seed 4242', 'algorithm version 1.0', 'at least 200 m apart', 'Pilot study 2025', 'Flat land', 'P001: moved from', 'Fenced off', 'P002: rejected. In a pond', 'points per km²', 'Lambert'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringNotContainsString('sufficient', $text);
        $this->assertStringNotContainsString('AI', $text);

        $sheet = $this->ask('GET', "/sampling-plans/{$id}/export?format=sheet")->assertOk()->json('data');
        $this->assertSame([10, 1, 'Baseline'], [count($sheet['map']['points']), count($sheet['visits']), $sheet['plan']['name']]);
    }

    public function test_every_method_has_a_summary(): void
    {
        $line = ['type' => 'LineString', 'coordinates' => [[90.3, 23.7], [90.3, 23.8]]];
        foreach ([
            'square grid with a spacing of 2,000.0 m' => ['method' => 'grid', 'settings' => ['spacing' => 2000]],
            'along the line' => ['method' => 'line', 'area' => null, 'area_source' => null, 'line' => $line, 'settings' => ['by' => 'count', 'count' => 5]],
        ] as $part => $values) {
            $id = $this->plan($values)['id'];
            $this->generate($id)->assertOk();
            $this->assertStringContainsString($part, $this->file($id, 'txt'));
        }
        $id = $this->plan(['method' => 'stratified', 'settings' => ['count' => 9, 'share' => 'equal']])['id'];
        $this->ask('PUT', "/sampling-plans/{$id}/strata", ['version' => 1, 'zones' => [['name' => 'All', 'geometry' => self::box()]]])->assertOk();
        $this->generate($id)->assertOk();
        $this->assertStringContainsString('- All: ', $this->file($id, 'txt'));
        $id = $this->plan(['method' => 'manual', 'settings' => []])['id'];
        $this->assertStringContainsString('chosen by the researchers', $this->file($id, 'txt'));
    }
}
