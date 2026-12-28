<?php

namespace App\Services\Map;

use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Services\Access\ActivityLogger;
use App\Support\Map\LandCover;
use App\Support\Map\SystemLayers;
use Closure;
use RuntimeException;

/**
 * Imports the shared layers from their downloaded files. Doing it twice changes nothing.
 * Runs outside any organization (console).
 */
class LayerImport
{
    public function __construct(private readonly LayerLoader $loader, private readonly ActivityLogger $activity) {}

    /**
     * @param  Closure(int): void|null  $progress
     * @return MapLayerVersion|null NULL: this file was imported before
     */
    public function run(string $code, bool $force = false, ?Closure $progress = null): ?MapLayerVersion
    {
        $source = SystemLayers::all()[$code] ?? throw new RuntimeException("There is no system layer \"{$code}\".");
        $hash = SystemLayers::fingerprint($source);
        $layer = MapLayer::query()->with('currentVersion')->firstWhere('code', $code);
        if (! $force && $layer?->currentVersion?->file_hash === $hash) {
            return null;
        }
        $isNew = $layer === null;
        if ($isNew) {
            $layer = $this->describe(new MapLayer, $code, $source);
        }
        $version = $layer->versions()->create([
            'number' => (int) $layer->versions()->max('number') + 1, 'status' => 'waiting', 'file_hash' => $hash,
            'file_name' => implode(', ', $source['files']), 'data_date' => SystemLayers::dataDate($source),
        ]);
        $folder = config('map.data_path').DIRECTORY_SEPARATOR.$source['folder'];
        $source['shapes'] === null ? $this->raster($layer, $version, $folder) : $this->loader->load($layer, $version, $source['shapes']($folder), $progress);

        $this->describe($layer, $code, $source);
        if ($isNew) {
            $layer->forceFill(['status' => 'published'])->save();
        }
        $this->activity->log('map', 'layer_imported', "Map layer {$layer->name} imported", $layer, new: ['version' => $version->number, 'shapes' => $version->features_count, 'data_date' => $version->data_date]);

        return $version;
    }

    private function describe(MapLayer $layer, string $code, array $source): MapLayer
    {
        $layer->fill([...array_intersect_key($source, array_flip($layer->getFillable())), 'position' => array_search($code, array_keys(SystemLayers::all()), true)]);
        $layer->forceFill(['code' => $code, 'kind' => $source['kind'] ?? 'vector'])->save();

        return $layer;
    }

    /** Pictures stay in their files; the version only says that they are complete. */
    private function raster(MapLayer $layer, MapLayerVersion $version, string $folder): void
    {
        $dhaka = (new LandCover($folder))->at(90.4, 23.8);
        if ($dhaka === null) {
            $version->fill(['status' => 'failed', 'message' => 'The land cover files are not complete.'])->save();
            throw new RuntimeException($version->message);
        }
        $layer->versions()->where('status', 'ready')->get()->each(fn (MapLayerVersion $old) => $old->fill(['status' => 'replaced'])->save());
        $version->fill(['status' => 'ready', 'progress' => 100, 'imported_at' => now(), 'bounds' => [87, 18, 93, 27]])->save();
        $layer->forceFill(['current_version_id' => $version->id])->save();
    }
}
