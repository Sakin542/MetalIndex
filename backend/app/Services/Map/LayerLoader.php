<?php

namespace App\Services\Map;

use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Support\Map\BadShape;
use App\Support\Map\Geometry;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Writes shapes into a new version of a layer. Shapes that cannot be used are counted by
 * reason. The version that people see now stays until the new one is complete; when
 * something fails, the new one is emptied and the old one stays.
 */
class LayerLoader
{
    private const BATCH = 400;

    private const BATCH_BYTES = 8_000_000;

    private const COLUMNS = ['map_layer_version_id', 'source_id', 'name', 'name_bn', 'class', 'source_class', 'code', 'parent_code', 'from_zoom', 'size', 'west', 'south', 'east', 'north', 'properties', 'low', 'mid'];

    /**
     * @param  iterable<array<string, mixed>|BadShape>  $shapes  {geometry, source_id?, name?, name_bn?, class?, source_class?, code?, parent_code?, min_zoom?, max_from?, properties?}
     * @param  Closure(int): void|null  $progress  Called with the number of shapes read, now and then
     */
    public function load(MapLayer $layer, MapLayerVersion $version, iterable $shapes, ?Closure $progress = null, int $maxShapes = PHP_INT_MAX, int $maxPoints = PHP_INT_MAX): void
    {
        try {
            $this->write($version, $shapes, $progress, $maxShapes, $maxPoints);
            $this->finish($layer, $version);
        } catch (Throwable $e) {
            $this->clear($version);
            $version->fill(['status' => 'failed', 'message' => $e instanceof RuntimeException && ! $e instanceof \PDOException ? mb_substr($e->getMessage(), 0, 1000) : 'The import stopped because of an error.'])->save();

            throw $e;
        }
    }

    /** In small steps, so the table is not locked for long. */
    public function clear(MapLayerVersion $version): void
    {
        do {
            $gone = DB::table('map_features')->where('map_layer_version_id', $version->id)->limit(5000)->delete();
        } while ($gone > 0);
    }

    private function write(MapLayerVersion $version, iterable $shapes, ?Closure $progress, int $maxShapes, int $maxPoints): void
    {
        $version->fill(['status' => 'importing', 'message' => null])->save();
        [$rows, $bytes, $read, $points, $skipped, $fields, $types] = [[], 0, 0, 0, [], [], []];
        $box = [INF, INF, -INF, -INF];

        foreach ($shapes as $shape) {
            $read++;
            $read <= $maxShapes || throw new RuntimeException('This file has more than '.number_format($maxShapes).' shapes. Split it into smaller files.');
            try {
                if ($shape instanceof BadShape) {
                    throw $shape;
                }
                $geometry = Geometry::clean($shape['geometry'] ?? null);
                $points += Geometry::countPoints($geometry);
                $points <= $maxPoints || throw new RuntimeException('This file has more than '.number_format($maxPoints).' points. Simplify it first.');
                $own = Geometry::bounds($geometry);
                $row = $this->row($version->id, $shape, $geometry, $own);
            } catch (BadShape $e) {
                $skipped[$e->getMessage()] = ($skipped[$e->getMessage()] ?? 0) + 1;

                continue;
            }
            $box = [min($box[0], $own[0]), min($box[1], $own[1]), max($box[2], $own[2]), max($box[3], $own[3])];
            $types[Geometry::family($geometry['type'])] = true;
            $fields += array_flip(array_keys($shape['properties'] ?? []));
            $rows[] = $row;
            $bytes += strlen(end($row)) * 2;
            if (count($rows) >= self::BATCH || $bytes > self::BATCH_BYTES) {
                $this->insert($rows, $skipped);
                [$rows, $bytes] = [[], 0];
                $progress === null || $progress($read);
            }
        }
        $this->insert($rows, $skipped);
        $this->removeInvalid($version, $skipped);

        $count = DB::table('map_features')->where('map_layer_version_id', $version->id)->count();
        $count > 0 || throw new RuntimeException($read === 0 ? 'The file has no shapes.' : 'None of the shapes in this file can be used: '.implode(', ', array_keys($skipped)).'.');
        $version->fill([
            'features_count' => $count, 'points_count' => $points, 'skipped' => $skipped, 'bounds' => $box,
            'fields' => array_slice(array_map(strval(...), array_keys($fields)), 0, 100),
        ]);
        $version->setRelation('types', collect(array_keys($types)));
    }

    /** @return list<mixed> Values of COLUMNS and the shape */
    private function row(int $version, array $shape, array $geometry, array $box): array
    {
        $metres = hypot(($box[2] - $box[0]) * cos(deg2rad(($box[1] + $box[3]) / 2)), $box[3] - $box[1]) * 111_320;
        $family = Geometry::family($geometry['type']);
        // Shown once it is about four pixels long; points and named classes say themselves when.
        $zoom = $family === 'point' || $metres <= 0 ? 0 : (int) max(0, min(15, ceil(log(4 * 143_000 / $metres, 2))));
        $zoom = max(min($zoom, $shape['max_from'] ?? 15), $shape['min_zoom'] ?? 0);
        $mid = $zoom <= 13 ? $this->simplified($geometry, 0.00012, 5) : null;
        $low = $zoom <= 9 ? $this->simplified($geometry, 0.0018, 4) : null;
        $text = fn (string $key, int $length) => ($shape[$key] ?? null) === null || $shape[$key] === '' ? null : mb_substr((string) $shape[$key], 0, $length);

        return [
            $version, $text('source_id', 60), $text('name', 255), $text('name_bn', 255), $text('class', 40), $text('source_class', 60),
            $text('code', 40), $text('parent_code', 40), $zoom, round($metres, 1), ...$box,
            ($shape['properties'] ?? []) === [] ? null : json_encode($shape['properties'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            $low, $mid, Geometry::wkb($geometry),
        ];
    }

    private function simplified(array $geometry, float $tolerance, int $decimals): ?string
    {
        $simple = $geometry['type'] === 'Point' ? null : Geometry::simplify($geometry, $tolerance, $decimals);

        return $simple === null ? null : json_encode($simple);
    }

    /** @param  list<list<mixed>>  $rows  @param  array<string, int>  $skipped */
    private function insert(array $rows, array &$skipped): void
    {
        if ($rows === []) {
            return;
        }
        $one = '('.str_repeat('?,', count(self::COLUMNS))."ST_GeomFromWKB(?, 4326, 'axis-order=long-lat'))";
        $sql = 'INSERT INTO map_features ('.implode(',', self::COLUMNS).',geom) VALUES ';
        try {
            DB::insert($sql.implode(',', array_fill(0, count($rows), $one)), array_merge(...$rows));
        } catch (QueryException $e) {
            // Only errors about the shape itself (ER_GIS_*); everything else stops the import.
            if (! in_array($e->errorInfo[1] ?? 0, [3037, 3055, 3516, 3616, 3617, 3732, 3733], true)) {
                throw new RuntimeException('The database refused the shapes.', previous: $e);
            }
            if (count($rows) === 1) {
                $skipped['that the database cannot read'] = ($skipped['that the database cannot read'] ?? 0) + 1;

                return;
            }
            foreach (array_chunk($rows, (int) ceil(count($rows) / 2)) as $half) {
                $this->insert($half, $skipped);
            }
        }
    }

    /**
     * Areas that cross themselves give wrong answers to "is it inside". Often it is only a
     * matter of points less than a millimetre apart: then rounding to 1 cm, 10 cm or 1 m helps.
     */
    private function removeInvalid(MapLayerVersion $version, array &$skipped): void
    {
        $invalid = fn (?Collection $among) => DB::table('map_features')->where('map_layer_version_id', $version->id)
            ->when($among !== null, fn ($q) => $q->whereIn('id', $among))
            ->whereRaw("ST_GeometryType(geom) IN ('POLYGON', 'MULTIPOLYGON') AND NOT ST_IsValid(geom)")->pluck('id');
        $bad = $invalid(null);
        foreach ([7, 6, 5] as $decimals) {
            foreach ($bad->take(2000) as $id) {
                $shape = json_decode(DB::selectOne('SELECT ST_AsGeoJSON(geom, ?) AS shape FROM map_features WHERE id = ?', [$decimals, $id])->shape, true);
                try {
                    DB::update("UPDATE map_features SET geom = ST_GeomFromWKB(?, 4326, 'axis-order=long-lat') WHERE id = ? AND ST_IsValid(ST_GeomFromWKB(?, 4326, 'axis-order=long-lat'))",
                        [$wkb = Geometry::wkb(Geometry::clean($shape)), $id, $wkb]);
                } catch (BadShape|QueryException) {
                    // Too small to survive the rounding: stays as it was and is removed below.
                }
            }
            $bad = $bad->isEmpty() ? $bad : $invalid($bad);
        }
        foreach ($bad->chunk(1000) as $ids) {
            DB::table('map_features')->whereIn('id', $ids)->delete();
        }
        if ($bad->isNotEmpty()) {
            $skipped['with an outline that crosses itself'] = $bad->count();
        }
    }

    private function finish(MapLayer $layer, MapLayerVersion $version): void
    {
        $types = $version->getRelation('types');
        $version->unsetRelation('types');
        $old = DB::transaction(function () use ($layer, $version, $types) {
            $version->fill(['status' => 'ready', 'progress' => 100, 'imported_at' => now()])->save();
            $old = $layer->versions()->where('status', 'ready')->whereKeyNot($version->id)->get();
            $old->each(fn (MapLayerVersion $v) => $v->fill(['status' => 'replaced'])->save());
            $layer->forceFill(['current_version_id' => $version->id, 'geometry_type' => $types->count() === 1 ? $types->first() : 'mixed', 'data_date' => $version->data_date ?? $layer->data_date])->save();

            return $old;
        });
        $old->each($this->clear(...));
    }
}
