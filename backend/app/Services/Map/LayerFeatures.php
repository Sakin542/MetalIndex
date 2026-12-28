<?php

namespace App\Services\Map;

use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Support\Map\Box;
use Illuminate\Support\Facades\DB;

/**
 * Reads the shapes of a layer. The caller has checked that the person may see the layer.
 * Shapes for display are simplified by zoom; everything that is measured uses the original.
 */
class LayerFeatures
{
    /**
     * From this zoom on the shown part is small and nearly all shapes are large enough to be
     * drawn, so the spatial index finds them fastest. Before, few shapes are large enough.
     */
    private const SPATIAL_FROM = 14;

    private const FEW = 6000;

    /**
     * The visible part as GeoJSON text (not decoded: these answers are large).
     *
     * @return array{json: string, shown: int, truncated: bool}
     */
    public function inBox(MapLayerVersion $version, Box $box, int $zoom, int $limit): array
    {
        $shape = match (true) {
            $zoom <= 9 => 'COALESCE(low, mid, ST_AsGeoJSON(geom, 5))',
            $zoom <= 13 => 'COALESCE(mid, ST_AsGeoJSON(geom, 6))',
            // A very long outline, like the coast, stays simplified (13 m).
            default => 'IF(LENGTH(mid) > 60000, mid, ST_AsGeoJSON(geom, 6))',
        };
        // Sorted here: MySQL would carry the shapes through its sort, and the coast alone is too large for that.
        $found = $zoom >= self::SPATIAL_FROM && $version->features_count > self::FEW
            ? DB::select("SELECT id, from_zoom AS z, size AS s FROM map_features FORCE INDEX (map_features_geom_spatial)
                WHERE map_layer_version_id = ? AND from_zoom <= ? AND MBRIntersects(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat'))", [$version->id, $zoom, $box->wkt()])
            : DB::select('SELECT id, from_zoom AS z, size AS s FROM map_features FORCE INDEX (map_features_shown_index)
                WHERE map_layer_version_id = ? AND from_zoom <= ? AND west <= ? AND east >= ? AND south <= ? AND north >= ?', [$version->id, $zoom, $box->east, $box->west, $box->north, $box->south]);
        // The largest first, so a cut leaves out the least.
        usort($found, fn (object $a, object $b) => $a->z <=> $b->z ?: $b->s <=> $a->s);
        $truncated = count($found) > $limit;
        $ids = array_column(array_slice($found, 0, $limit), 'id');
        $rows = $ids === [] ? [] : DB::table('map_features')->whereIntegerInRaw('id', $ids)
            ->selectRaw("id, name, name_bn, class, source_class, code, properties, {$shape} AS shape")->get()->keyBy('id');
        $features = [];
        foreach ($ids as $id) {
            $row = $rows[$id];
            $properties = array_filter(['name' => $row->name, 'name_bn' => $row->name_bn, 'class' => $row->class, 'source_class' => $row->source_class, 'code' => $row->code], fn (?string $v) => $v !== null);
            $features[] = '{"type":"Feature","id":'.$row->id.',"properties":'.json_encode([...(json_decode($row->properties ?? '[]', true) ?: []), ...$properties] ?: (object) [], JSON_UNESCAPED_UNICODE)
                .',"geometry":'.$row->shape.'}';
        }

        return ['json' => '{"type":"FeatureCollection","features":['.implode(',', $features).']}', 'shown' => count($features), 'truncated' => $truncated];
    }

    /** Current versions of the administrative levels: code of the layer => version */
    public function areaVersions(): array
    {
        return MapLayer::query()->whereNull('organization_id')->where('status', 'published')->whereNotNull('current_version_id')
            ->whereIn('code', ['admin_division', 'admin_district', 'admin_upazila', 'admin_union'])->orderBy('position')->pluck('current_version_id', 'code')->all();
    }

    /**
     * The shape a filter like "district:3026" or "union:<ID of the source>" means.
     *
     * @return int|null ID of the feature
     */
    public function area(string $text): ?int
    {
        [$level, $code] = explode(':', $text, 2);
        $version = $this->areaVersions()["admin_{$level}"] ?? null;

        return $version === null ? null : DB::table('map_features')->where('map_layer_version_id', $version)
            ->where($level === 'union' ? 'source_id' : 'code', $code)->value('id');
    }
}
