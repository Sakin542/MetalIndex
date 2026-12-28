<?php

namespace Tests\Unit\Map;

use App\Support\Map\BadShape;
use App\Support\Map\Box;
use App\Support\Map\CoordinateText;
use App\Support\Map\GeoJsonFile;
use App\Support\Map\Geometry;
use App\Support\Map\KmlFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Readers and geometry. All shapes here are made up for the tests. */
class MapFilesTest extends TestCase
{
    private const SQUARE = [[90.0, 23.0], [90.1, 23.0], [90.1, 23.1], [90.0, 23.1], [90.0, 23.0]];

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'map');
        file_put_contents($path, $content);

        return $path;
    }

    private function features(string $content, string $type = GeoJsonFile::class): array
    {
        $path = $this->file($content);
        try {
            return iterator_to_array($type::features($path), false);
        } finally {
            unlink($path);
        }
    }

    public function test_it_reads_features_with_brackets_and_quotes_in_their_text(): void
    {
        $rows = [];
        foreach (['plain', 'a } and ] and { [', "quote \" and \\ back\\\\", 'নদী'] as $name) {
            $rows[] = ['type' => 'Feature', 'properties' => ['name' => $name], 'geometry' => ['type' => 'Point', 'coordinates' => [90.4, 23.7]]];
        }
        $read = $this->features("\xEF\xBB\xBF".json_encode(['type' => 'FeatureCollection', 'features' => $rows]));

        $this->assertSame($rows, $read);
    }

    public function test_a_feature_that_spans_two_reads_is_complete(): void
    {
        $long = str_repeat('x', 1_500_000);
        $read = $this->features(json_encode(['type' => 'FeatureCollection', 'features' => [
            ['type' => 'Feature', 'properties' => ['name' => $long], 'geometry' => null], ['type' => 'Feature', 'properties' => ['name' => 'second'], 'geometry' => null],
        ]]));

        $this->assertSame([$long, 'second'], array_map(fn (array $f) => $f['properties']['name'], $read));
    }

    public function test_another_coordinate_system_is_refused_wherever_it_stands(): void
    {
        $crs = '"crs":{"type":"name","properties":{"name":"urn:ogc:def:crs:EPSG::32646"}}';
        $features = '"features":[{"type":"Feature","properties":{},"geometry":{"type":"Point","coordinates":[1,2]}}]';
        foreach (["{\"type\":\"FeatureCollection\",{$crs},{$features}}", "{\"type\":\"FeatureCollection\",{$features},{$crs}}"] as $content) {
            try {
                $this->features($content);
                $this->fail('It was read.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('EPSG::32646', $e->getMessage());
            }
        }
        $ok = '"crs":{"type":"name","properties":{"name":"urn:ogc:def:crs:OGC:1.3:CRS84"}}';
        $this->assertCount(1, $this->features("{\"type\":\"FeatureCollection\",{$ok},{$features}}"));
    }

    #[DataProvider('brokenFiles')]
    public function test_broken_files_are_refused(string $content): void
    {
        $this->expectException(RuntimeException::class);
        $this->features($content);
    }

    public static function brokenFiles(): array
    {
        return [
            'text' => ['hello'], 'empty' => [''], 'cut off' => ['{"type":"FeatureCollection","features":[{"type":"Feature","prop'],
            'not json inside' => ['{"type":"FeatureCollection","features":[{oops}]}'], 'no list' => ['{"type":"FeatureCollection"}'],
        ];
    }

    public function test_kml_shapes_become_features(): void
    {
        [$area, $road, $bad] = $this->features('<?xml version="1.0"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>
            <Placemark><name>Field &lt;b&gt;</name><ExtendedData><Data name="owner"><value>Test</value></Data></ExtendedData><Polygon><outerBoundaryIs><LinearRing><coordinates>90,23,5 90.1,23,5 90.1,23.1,5 90,23,5</coordinates></LinearRing></outerBoundaryIs></Polygon></Placemark>
            <Placemark><LineString><coordinates>90,23 90.2,23.2</coordinates></LineString></Placemark>
            <Placemark><Point><coordinates>north,east</coordinates></Point></Placemark></Document></kml>', KmlFile::class);

        $this->assertSame(['name' => 'Field <b>', 'owner' => 'Test'], $area['properties']);
        $this->assertSame([[[90.0, 23.0], [90.1, 23.0], [90.1, 23.1], [90.0, 23.0]]], $area['geometry']['coordinates']);
        $this->assertSame('LineString', $road['geometry']['type']);
        $this->assertInstanceOf(BadShape::class, $bad);
    }

    public function test_kml_with_entities_is_refused(): void
    {
        $this->expectExceptionMessage('document type definition');
        $this->features('<?xml version="1.0"?><!DOCTYPE kml [<!ENTITY x SYSTEM "file:///etc/passwd">]><kml><Placemark><name>&x;</name></Placemark></kml>', KmlFile::class);
    }

    public function test_links_in_kml_are_not_followed(): void
    {
        $this->assertSame([], $this->features('<?xml version="1.0"?><kml><NetworkLink><Link><href>http://127.0.0.1/secret.kml</href></Link></NetworkLink></kml>', KmlFile::class));
    }

    #[DataProvider('badShapes')]
    public function test_a_shape_that_cannot_be_used_says_why(mixed $geometry, string $why): void
    {
        $this->expectException(BadShape::class);
        $this->expectExceptionMessage($why);
        Geometry::clean($geometry);
    }

    public static function badShapes(): array
    {
        return [
            [null, 'without a shape'], [['type' => 'GeometryCollection', 'geometries' => []], 'not supported'],
            [['type' => 'Point', 'coordinates' => ['90', 23]], 'not a number'], [['type' => 'Point', 'coordinates' => [23, 90.5]], 'outside the Earth'],
            [['type' => 'Polygon', 'coordinates' => [[[90, 23], [90.1, 23], [90.1, 23.1], [90, 23.1]]]], 'not closed'],
            [['type' => 'Polygon', 'coordinates' => [[[90, 23], [90.1, 23], [90, 23]]]], 'less than three corners'],
            [['type' => 'LineString', 'coordinates' => [[90, 23], [90, 23]]], 'single point'],
        ];
    }

    public function test_longitude_stays_first_and_heights_are_dropped(): void
    {
        $clean = Geometry::clean(['type' => 'Point', 'coordinates' => [90.4074423, 23.7104123, 12]]);
        $this->assertSame([90.4074423, 23.7104123], $clean['coordinates']);
        $this->assertSame([1 => 90.4074423, 2 => 23.7104123], unpack('e2', Geometry::wkb($clean), 5));
    }

    public function test_simplifying_keeps_corners_and_drops_what_is_too_small(): void
    {
        $line = ['type' => 'LineString', 'coordinates' => [[90, 23], [90.05, 23.00001], [90.1, 23], [90.1, 23.1]]];
        $this->assertSame([[90.0, 23.0], [90.1, 23.0], [90.1, 23.1]], Geometry::simplify($line, 0.001, 4)['coordinates']);
        $tiny = ['type' => 'Polygon', 'coordinates' => [[[90, 23], [90.0001, 23], [90.0001, 23.0001], [90, 23]]]];
        $this->assertNull(Geometry::simplify($tiny, 0.001, 4));
    }

    public function test_the_point_inside_an_area_avoids_its_hole(): void
    {
        $hole = [[90.02, 23.02], [90.08, 23.02], [90.08, 23.08], [90.02, 23.08], [90.02, 23.02]];
        [$x, $y] = Geometry::inside(['type' => 'Polygon', 'coordinates' => [self::SQUARE, $hole]]);
        $this->assertTrue($x > 90 && $x < 90.02 || $x > 90.08 && $x < 90.1);
        $this->assertEqualsWithDelta(23.05, $y, 0.001);
    }

    public function test_a_part_of_the_map(): void
    {
        $this->assertSame([89.0, 22.0, 91.0, 24.0], array_values((array) Box::parse('89,22,91,24')));
        foreach (['', '1,2,3', '91,22,89,24', 'a,b,c,d', '89,22,91,24;', null] as $wrong) {
            $this->assertNull(Box::parse($wrong));
        }
    }

    #[DataProvider('coordinates')]
    public function test_coordinates_in_one_box(string $text, ?array $place, ?string $warning = null): void
    {
        $read = CoordinateText::read($text);
        if ($place === null) {
            $this->assertNull($read);

            return;
        }
        $this->assertEqualsWithDelta($place, [$read['latitude'], $read['longitude']], 0.00001);
        $warning === null ? $this->assertNull($read['warning']) : $this->assertStringContainsString($warning, $read['warning']);
    }

    public static function coordinates(): array
    {
        return [
            'decimal' => ['23.7104, 90.4074', [23.7104, 90.4074]], 'with a space' => ['23.7104 90.4074', [23.7104, 90.4074]],
            'letters' => ['23.7104 N, 90.4074 E', [23.7104, 90.4074]], 'longitude first with letters' => ['90.4074 E 23.7104 N', [23.7104, 90.4074]],
            'degrees' => ['23°42\'37.44"N 90°24\'26.64"E', [23.7104, 90.4074]], 'degrees without signs' => ['23 42 37.44 N, 90 24 26.64 E', [23.7104, 90.4074]],
            'other half of the world' => ['-33.86, 151.2', [-33.86, 151.2]],
            'swapped, impossible' => ['151.2, -33.86', [-33.86, 151.2], 'larger than 90'], 'swapped, both possible' => ['89.4074, 23.7104', [89.4074, 23.7104], 'wrong way round'],
            'a name' => ['Dhaka', null], 'one number' => ['23.7104', null], 'a code' => ['SITE-0001', null], 'out of range' => ['95, 200', null],
        ];
    }
}
