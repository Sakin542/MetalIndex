<?php

namespace Tests\Feature\Map;

use App\Models\Project;
use App\Models\SamplingSite;
use App\Services\Map\Places\PlaceSearch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The outside service is always a fake one. */
class MapSearchTest extends MapTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Cache::flush();
        config(['map.search.pause_ms' => 0, 'map.search.provider' => 'nominatim']);
        $this->actingAs($this->viewer);
    }

    public function test_own_search_finds_only_what_the_person_sees_and_asks_nobody(): void
    {
        $this->site(['site_name' => 'Buriganga north']);
        SamplingSite::factory()->create(['project_id' => Project::factory()->create(['name' => 'Buriganga secret'])->id, 'site_name' => 'Buriganga hidden']);
        $this->system('admin_division', [['geometry' => self::box(90, 23, 91, 24), 'name' => 'Dhaka', 'code' => '30', 'parent_code' => 'BD']]);
        $this->system('admin_district', [['geometry' => self::box(90.4, 23.4, 90.6, 23.6), 'name' => 'Burichar', 'name_bn' => 'বুড়িচর', 'code' => '3001', 'parent_code' => '30']]);
        $found = $this->ask('GET', '/map/search?q=buri')->assertOk()->json('data');
        $this->assertSame(['Buriganga north'], array_column($found['sites'], 'name'));
        $this->assertSame([], $found['projects']);
        $this->assertSame([['district:3001', 'District, Dhaka']], array_map(fn (array $a) => [$a['id'], $a['detail']], $found['areas']));
        $this->assertEqualsWithDelta([90.4, 23.4, 90.6, 23.6], $found['areas'][0]['bounds'], 1e-6);
        $this->assertSame('Burichar', $this->ask('GET', '/map/search?q='.urlencode('বুড়ি'))->json('data.areas.0.name'));
        $this->assertSame([], $this->ask('GET', '/map/search?q=%25')->json('data.sites'));
        $this->ask('GET', '/map/search?q=23.7,90.4')->assertJsonPath('data.coordinates.latitude', 23.7)->assertJsonPath('data.sites', []);
        $this->ask('GET', '/map/areas?level=district&parent=30')->assertOk()->assertJsonPath('data.0.name', 'Burichar');
        $this->ask('GET', '/map/areas/district:3001')->assertOk()->assertJsonPath('data.geometry.type', 'Polygon');
        $this->ask('GET', '/map/areas/district:9999')->assertNotFound();
        Http::assertNothingSent();
    }

    private function answer(): array
    {
        return [['lat' => '23.7644', 'lon' => '90.3890', 'name' => 'Dhaka', 'display_name' => 'Dhaka, Bangladesh', 'boundingbox' => ['23.6', '23.9', '90.3', '90.5']]];
    }

    public function test_the_outside_service_gets_only_the_text_and_is_asked_once(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->answer())]);
        $this->ask('GET', '/map/places?q=Dhaka')->assertOk()->assertJsonPath('data.0.latitude', 23.7644)->assertJsonPath('data.0.bounds', [90.3, 23.6, 90.5, 23.9])->assertJsonPath('meta.attribution', '© OpenStreetMap contributors');
        $this->ask('GET', '/map/places?q='.urlencode('  dhaka '))->assertOk()->assertJsonPath('data.0.name', 'Dhaka');
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $this->assertSame(['q', 'format', 'limit', 'countrycodes', 'accept-language'], array_keys($query));

            return $request->hasHeader('User-Agent', config('map.search.user_agent')) && ! $request->hasHeader('Cookie') && ! str_contains(json_encode($request->headers()), $this->viewer->email);
        });
    }

    public function test_requests_wait_for_each_other(): void
    {
        config(['map.search.pause_ms' => 300]);
        Http::fake(['*' => Http::response([])]);
        $start = microtime(true);
        $this->ask('GET', '/map/places?q=one')->assertOk();
        $this->ask('GET', '/map/places?q=two')->assertOk();
        $this->assertGreaterThan(0.29, microtime(true) - $start);
    }

    public function test_when_it_fails_the_own_search_still_works(): void
    {
        $this->site(['site_name' => 'Turag']);
        foreach ([fn () => throw new ConnectionException('timeout'), Http::response('', 503), Http::response('<html>', 200)] as $i => $failure) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $failure]);
            $this->ask('GET', "/map/places?q=place{$i}")->assertStatus(503)->assertJsonPath('success', false);
        }
        $this->ask('GET', '/map/search?q=turag')->assertOk()->assertJsonPath('data.sites.0.name', 'Turag');
    }

    public function test_too_many_requests_and_addresses_inside_the_network(): void
    {
        Http::fake(['*' => Http::response([])]);
        for ($i = 0; $i < 15; $i++) {
            $this->ask('GET', "/map/places?q=place{$i}")->assertOk();
        }
        $this->ask('GET', '/map/places?q=more')->assertTooManyRequests();

        foreach (['http://nominatim.example.org', 'https://127.0.0.1/x', 'https://localhost/x', 'https://169.254.169.254/x', 'https://[::1]/x', 'https://db.internal/x'] as $address) {
            config(['map.search.url' => $address]);
            try {
                app(PlaceSearch::class)->find('unknown');
                $this->fail($address);
            } catch (\App\Services\Map\Places\PlaceSearchFailed) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertSentCount(15);
    }

    public function test_it_can_be_switched_off(): void
    {
        config(['map.search.provider' => '']);
        $this->ask('GET', '/map/places?q=Dhaka')->assertOk()->assertJsonPath('data', []);
        $this->ask('GET', '/map/search?q=Dhaka')->assertJsonPath('meta.outside_search', false);
        Http::assertNothingSent();
    }
}
