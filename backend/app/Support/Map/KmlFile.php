<?php

namespace App\Support\Map;

use Generator;
use RuntimeException;
use XMLReader;

/**
 * The placemarks of a KML file as GeoJSON features. KML is always WGS 84. Read with PHP's
 * own XML reader: no DOCTYPE, no entities, and links in the file are never opened.
 */
final class KmlFile
{
    /** @return Generator<int, array<string, mixed>|BadShape> */
    public static function features(string $path): Generator
    {
        // Entities can only be defined in a DOCTYPE, which stands before the first element.
        $head = (string) file_get_contents($path, length: 200_000);
        preg_match('/^\s*(\xEF\xBB\xBF)?\s*<(\?xml|kml|!--)/i', $head) === 1 || throw new RuntimeException('This is not a KML file.');
        $reader = new XMLReader;
        $errors = libxml_use_internal_errors(true);
        try {
            $reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT) || throw new RuntimeException('The file cannot be read.');
            $count = 0;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                    throw new RuntimeException('This KML file has a document type definition. For safety such files are refused.');
                }
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Placemark') {
                    $xml = $reader->readOuterXml();
                    $mark = $xml === '' ? false : simplexml_load_string($xml, options: LIBXML_NONET);
                    $mark !== false || throw new RuntimeException('This KML file is damaged.');
                    try {
                        $feature = self::feature($mark);
                    } catch (BadShape $e) {
                        $feature = $e; // counted by the import, which goes on
                    }
                    yield $count++ => $feature;
                }
            }
            libxml_get_last_error() === false || throw new RuntimeException('This KML file is damaged.');
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }

    private static function feature(\SimpleXMLElement $mark): array
    {
        $properties = ['name' => trim((string) self::first($mark, 'name')), 'description' => trim((string) self::first($mark, 'description'))];
        foreach (self::all($mark, 'Data') as $data) {
            $properties[(string) $data['name']] = trim((string) self::first($data, 'value'));
        }
        foreach (self::all($mark, 'SimpleData') as $data) {
            $properties[(string) $data['name']] = trim((string) $data);
        }
        $shapes = [];
        foreach ($mark->xpath('.//*[local-name()="Point" or local-name()="LineString" or local-name()="Polygon"]') ?: [] as $shape) {
            $shapes[] = match ($shape->getName()) {
                'Point' => ['Point', self::path($shape)[0] ?? []],
                'LineString' => ['LineString', self::path($shape)],
                default => ['Polygon', array_map(self::path(...), [...self::all($shape, 'outerBoundaryIs'), ...self::all($shape, 'innerBoundaryIs')])],
            };
        }
        $types = array_unique(array_column($shapes, 0));
        $geometry = match (true) {
            $shapes === [] => null,
            count($shapes) === 1 => ['type' => $shapes[0][0], 'coordinates' => $shapes[0][1]],
            count($types) === 1 => ['type' => 'Multi'.$types[0], 'coordinates' => array_column($shapes, 1)],
            default => ['type' => 'GeometryCollection'],
        };

        return ['type' => 'Feature', 'id' => (string) $mark['id'] ?: null, 'properties' => array_filter($properties, fn (string $v) => $v !== ''), 'geometry' => $geometry];
    }

    /** "longitude,latitude[,height] longitude,latitude ..." @return list<array{float, float}> */
    private static function path(\SimpleXMLElement $shape): array
    {
        $points = [];
        foreach (preg_split('/\s+/', trim((string) (self::all($shape, 'coordinates')[0] ?? '')), flags: PREG_SPLIT_NO_EMPTY) as $tuple) {
            $parts = explode(',', $tuple);
            isset($parts[1]) && is_numeric($parts[0]) && is_numeric($parts[1]) || throw new BadShape('with a coordinate that is not a number');
            $points[] = [(float) $parts[0], (float) $parts[1]];
        }

        return $points;
    }

    /** @return list<\SimpleXMLElement> */
    private static function all(\SimpleXMLElement $in, string $name): array
    {
        return $in->xpath('.//*[local-name()="'.$name.'"]') ?: [];
    }

    private static function first(\SimpleXMLElement $in, string $name): ?\SimpleXMLElement
    {
        return ($in->xpath('./*[local-name()="'.$name.'"]') ?: [null])[0];
    }
}
