<?php

namespace App\Support\Map;

use Generator;
use RuntimeException;

/**
 * The features of a GeoJSON file one after the other, so a file of several hundred
 * megabytes needs no more memory than its largest feature.
 */
final class GeoJsonFile
{
    private const WGS84 = '/^(urn:ogc:def:crs:)?(OGC:(1\.3)?:?CRS84|EPSG:(\S*:)?4326)$/i';

    /** A single feature may not be larger than this. */
    private const MAX_FEATURE = 64_000_000;

    /** @return Generator<int, array<string, mixed>> Key: position in the file in bytes */
    public static function features(string $path): Generator
    {
        $file = fopen($path, 'rb') ?: throw new RuntimeException('The file cannot be read.');
        try {
            $buffer = (string) fread($file, 1 << 20);
            $buffer = str_starts_with($buffer, "\xEF\xBB\xBF") ? substr($buffer, 3) : $buffer;
            if (preg_match('/^\s*\{/', $buffer) !== 1) {
                throw new RuntimeException('This is not a GeoJSON file.');
            }
            // The list may only start late when a long header or the CRS comes first.
            if (preg_match('/"features"\s*:\s*\[/', $buffer, $m, PREG_OFFSET_CAPTURE) !== 1) {
                yield from self::whole($file, $buffer);

                return;
            }
            self::checkCrs(substr($buffer, 0, $m[0][1]));
            $at = $m[0][1] + strlen($m[0][0]);
            $read = strlen($buffer);
            $end = false;
            while (! $end) {
                [$start, $depth, $i, $quoted] = [null, 0, $at, false];
                while (true) {
                    if ($quoted) {
                        $i += strcspn($buffer, '"\\', $i);
                    } else {
                        $i += strcspn($buffer, '{}"]', $i);
                        // Between two features only a comma and spaces: "]" closes the list.
                        if ($depth > 0) {
                            while (isset($buffer[$i]) && $buffer[$i] === ']') {
                                $i += 1 + strcspn($buffer, '{}"]', $i + 1);
                            }
                        }
                    }
                    if (! isset($buffer[$i]) || ($quoted && $buffer[$i] === '\\' && ! isset($buffer[$i + 1]))) {
                        $more = fread($file, 1 << 20);
                        if ($more === '' || $more === false) {
                            throw new RuntimeException('The file ends in the middle of a shape. It may be damaged.');
                        }
                        $read += strlen($more);
                        // Drop what is done, keep the feature that is being read.
                        $drop = $start ?? $i;
                        $buffer = substr($buffer, $drop).$more;
                        $i -= $drop;
                        $start = $start === null ? null : 0;
                        strlen($buffer) <= self::MAX_FEATURE || throw new RuntimeException('One shape in this file is too large.');

                        continue;
                    }
                    $char = $buffer[$i++];
                    if ($quoted) {
                        $char === '\\' ? $i++ : $quoted = false;
                    } elseif ($char === '"') {
                        $quoted = true;
                    } elseif ($char === '{') {
                        $start ??= $i - 1;
                        $depth++;
                    } elseif ($char === '}') {
                        if (--$depth === 0) {
                            break;
                        }
                        $depth > 0 || throw new RuntimeException('This is not a valid GeoJSON file.');
                    } else { // the end of the list
                        $end = true;
                        break;
                    }
                }
                $at = $i;
                if (! $end) {
                    $feature = json_decode(substr($buffer, $start, $i - $start), true, 32);
                    is_array($feature) || throw new RuntimeException('This is not a valid GeoJSON file.');
                    yield $read - strlen($buffer) + $i => $feature;
                }
            }
            // The CRS may stand behind the features.
            self::checkCrs(substr($buffer, $at).stream_get_contents($file, 100_000));
        } finally {
            fclose($file);
        }
    }

    /** A single feature or geometry. @param  resource  $file */
    private static function whole($file, string $buffer): Generator
    {
        $text = $buffer.stream_get_contents($file, self::MAX_FEATURE);
        $json = json_decode($text, true, 32);
        is_array($json) && is_string($json['type'] ?? null) || throw new RuntimeException('This is not a valid GeoJSON file.');
        self::checkCrs($text);
        $json['type'] !== 'FeatureCollection' || throw new RuntimeException('The file has no shapes.');
        yield strlen($text) => $json['type'] === 'Feature' ? $json : ['type' => 'Feature', 'properties' => [], 'geometry' => $json];
    }

    private static function checkCrs(string $text): void
    {
        if (preg_match('/"crs"\s*:\s*(\{.*)/s', $text, $m) !== 1) {
            return; // GeoJSON without one is WGS 84 (RFC 7946)
        }
        $name = preg_match('/"name"\s*:\s*"([^"]*)"\s*\}/', $m[1], $n) === 1 ? $n[1] : '';
        preg_match(self::WGS84, $name) === 1
            || throw new RuntimeException('This file uses the coordinate system "'.mb_substr($name, 0, 80).'". Save it as WGS 84 (EPSG:4326) first, for example in QGIS.');
    }
}
