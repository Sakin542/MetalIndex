<?php

namespace App\Services\Spatial;

use App\Exceptions\ApiException;
use App\Models\MapLayer;
use App\Support\Map\Box;
use App\Support\Map\LandClasses;
use App\Support\Spatial\SpatialLayerKeys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The original shapes of map layers around the sites of an analysis, with the source and date of each layer. */
class SpatialShapes
{
    /** Published system layers and those of the project that analyses can use. @return list<array{key: string, label: string, source: array<string, mixed>}> */
    public function options(int $projectId): array
    {
        $layers = $this->published($projectId)->with('currentVersion')->get();
        $system = $layers->whereNull('organization_id')->keyBy('code');
        $options = [];
        foreach (['industrial', 'river', 'canal', 'road', 'lake', 'farmland'] as $key) {
            $layer = $system[SpatialLayerKeys::code($key)] ?? null;
            $layer === null || $options[] = ['key' => $key, 'label' => SpatialLayerKeys::label($key), 'source' => self::source($layer)];
        }
        foreach ($layers->whereNotNull('organization_id') as $layer) {
            $options[] = ['key' => "layer:{$layer->id}", 'label' => $layer->name, 'source' => self::source($layer)];
        }

        return $options;
    }

    /** @return Builder<MapLayer> */
    private function published(int $projectId): Builder
    {
        return MapLayer::query()->where('status', 'published')->where('kind', 'vector')->whereNotNull('current_version_id')
            ->where(fn (Builder $q) => $q->whereNull('organization_id')->orWhere('project_id', $projectId))->orderBy('position')->orderBy('id');
    }

    /**
     * @param  list<array{lng: float, lat: float}>  $places
     * @param  float  $metres  How far around them
     * @return array{shapes: list<array{wkb: string, name: string|null, class: string|null}>, source: array<string, mixed>}|null NULL: there is no such layer
     */
    public function around(string $key, int $projectId, array $places, float $metres): ?array
    {
        $layer = $this->published($projectId)->with('currentVersion')
            ->when(str_starts_with($key, 'layer:'), fn (Builder $q) => $q->whereNotNull('organization_id')->whereKey((int) substr($key, 6)), fn (Builder $q) => $q->whereNull('organization_id')->where('code', SpatialLayerKeys::code($key)))->first();
        if ($layer === null) {
            return null;
        }
        $corners = array_map(fn (float $lng, float $lat) => Box::around($lng, $lat, $metres * 1.02),
            [min(array_column($places, 'lng')), max(array_column($places, 'lng'))], [min(array_column($places, 'lat')), max(array_column($places, 'lat'))]);
        $box = Box::parse(implode(',', array_map(fn (float $v) => sprintf('%.7F', $v), [$corners[0]->west, $corners[0]->south, $corners[1]->east, $corners[1]->north])));
        $classes = SpatialLayerKeys::classes($key);
        $only = $classes === null ? '' : 'AND class IN ('.implode(',', array_fill(0, count($classes), '?')).')';
        $most = (int) config('spatial.limits.shapes');
        $found = DB::select("SELECT id, name, class, ST_AsWKB(geom, 'axis-order=long-lat') AS wkb FROM map_features FORCE INDEX (map_features_geom_spatial)
            WHERE map_layer_version_id = ? {$only} AND MBRIntersects(geom, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) LIMIT ".($most + 1), [$layer->current_version_id, ...($classes ?? []), $box->wkt()]);
        count($found) <= $most || throw ApiException::unprocessable("The layer {$layer->name} has more than ".number_format($most).' shapes around these sites. Use a smaller distance or fewer sites.');
        usort($found, fn (object $a, object $b) => $a->id <=> $b->id);

        return ['source' => self::source($layer), 'shapes' => array_map(fn (object $f) => [
            'wkb' => base64_encode($f->wkb), 'name' => $f->name, 'class' => $f->class === null ? 'Not named' : (LandClasses::ALL[$f->class][0] ?? $f->class),
        ], $found)];
    }

    /** @return array<string, mixed> */
    private static function source(MapLayer $layer): array
    {
        return [...$layer->only(['id', 'name', 'source', 'license', 'attribution', 'data_date', 'limitations']), 'layer_version' => $layer->currentVersion?->number, 'imported_at' => $layer->currentVersion?->imported_at?->toDateString()];
    }
}
