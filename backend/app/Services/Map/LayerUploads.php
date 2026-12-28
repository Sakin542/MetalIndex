<?php

namespace App\Services\Map;

use App\Jobs\ImportMapLayer;
use App\Models\MapLayer;
use App\Models\MapLayerVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Projects\ProjectTransaction;
use App\Support\Map\BadShape;
use App\Support\Map\GeoJsonFile;
use App\Support\Map\KmlFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Layers of a project. A file is read into a draft that only its author and the managers
 * see; it is published once it says where it comes from, under which license and whom to name.
 */
class LayerUploads
{
    private const NEEDED = ['source' => 'the source', 'license' => 'the license', 'attribution' => 'the attribution'];

    public function __construct(private readonly LayerLoader $loader, private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>  $values */
    public function create(User $user, Project $project, array $values, UploadedFile $file): MapLayer
    {
        $layer = ProjectTransaction::run($user, $project, 'create', function () use ($user, $project, $values) {
            $layer = (new MapLayer)->fill([...$values, 'project_id' => $project->id, 'position' => 100]);
            $layer->created_by = $user->getKey();
            $layer->save();

            return $layer;
        }, (new MapLayer)->fill(['project_id' => $project->id]));

        $this->read($user, $layer, $file);
        $this->activity->log('map', 'layer_uploaded', "Map layer {$layer->name} uploaded", $layer, new: ['file' => $file->getClientOriginalName()]);

        return $layer;
    }

    /** A new file for a layer. What people see now stays until the new one is complete. */
    public function replace(User $user, MapLayer $layer, UploadedFile $file): void
    {
        $layer->versions()->whereIn('status', ['waiting', 'importing'])->exists() && throw ValidationException::withMessages(['file' => ['Another file of this layer is still being read.']]);
        $this->read($user, $layer, $file);
        $this->activity->log('map', 'layer_file_replaced', "New file for map layer {$layer->name}", $layer, new: ['file' => $file->getClientOriginalName()]);
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $user, MapLayer $layer, array $values, int $version): MapLayer
    {
        return ProjectTransaction::run($user, $layer->project()->firstOrFail(), 'update', function ($project, MapLayer $layer) use ($values, $version) {
            $layer->requireVersion($version);
            $layer->fill($values);
            $changed = array_keys($layer->getDirty());
            if ($layer->status === 'published') {
                $this->requireSource($layer);
            }
            if ($changed === []) {
                return $layer;
            }
            $old = array_intersect_key($layer->getOriginal(), array_flip($changed));
            $renames = $layer->isDirty('name_field') && $layer->current_version_id !== null;
            $layer->save();
            $renames && $this->nameShapes($layer);
            $this->activity->log('map', 'layer_updated', "Map layer {$layer->name} edited", $layer, $old, array_intersect_key($layer->getAttributes(), $old));

            return $layer;
        }, $layer);
    }

    public function publish(User $user, MapLayer $layer): MapLayer
    {
        return $this->status($user, $layer, 'update', function (MapLayer $layer) {
            $layer->status === 'draft' || throw ValidationException::withMessages(['status' => ['Only a draft can be published.']]);
            $layer->current_version_id !== null || throw ValidationException::withMessages(['file' => ['The file has not been read yet, or it could not be used.']]);
            $this->requireSource($layer);

            return 'published';
        });
    }

    public function archive(User $user, MapLayer $layer): MapLayer
    {
        return $this->status($user, $layer, 'delete', fn (MapLayer $layer) => $layer->status === 'published' ? 'archived' : throw ValidationException::withMessages(['status' => ['Only a published layer can be archived.']]));
    }

    public function restore(User $user, MapLayer $layer): MapLayer
    {
        return $this->status($user, $layer, 'delete', fn (MapLayer $layer) => $layer->status === 'archived' ? 'published' : throw ValidationException::withMessages(['status' => ['This layer is not archived.']]));
    }

    /** Only drafts: nobody else has seen them. With their file. */
    public function discard(User $user, MapLayer $layer): void
    {
        $versions = ProjectTransaction::run($user, $layer->project()->firstOrFail(), 'update', function ($project, MapLayer $layer) {
            $layer->status === 'draft' || throw ValidationException::withMessages(['status' => ['Only a draft can be deleted. Archive this layer instead.']]);
            $versions = $layer->versions()->get();
            $layer->forceFill(['current_version_id' => null])->save();
            $versions->each(function (MapLayerVersion $version) {
                $this->loader->clear($version);
                $version->delete();
            });
            $layer->delete();
            $this->activity->log('map', 'layer_deleted', "Draft map layer {$layer->name} deleted", $layer);

            return $versions;
        }, $layer);
        $versions->each(fn (MapLayerVersion $version) => TenantFiles::delete($version->file_path));
    }

    /** Called by the queue for large files, directly for small ones. */
    public function process(MapLayerVersion $version): void
    {
        if ($version->status !== 'waiting') {
            return; // discarded, or already read
        }
        $path = TenantFiles::path((string) $version->file_path);
        $layer = $version->layer()->firstOrFail();
        $limits = config('map.limits');
        $this->loader->load($layer, $version, $this->shapes($path, $version, $layer->name_field), null, $limits['upload_shapes'], $limits['upload_points']);
    }

    public function fail(MapLayerVersion $version): void
    {
        $this->loader->clear($version);
        $version->fill(['status' => 'failed', 'message' => 'Reading the file took too long or stopped. Try a smaller file.'])->save();
    }

    private function read(User $user, MapLayer $layer, UploadedFile $file): void
    {
        $isKml = strtolower($file->getClientOriginalExtension()) === 'kml';
        $version = $layer->versions()->make([
            'number' => (int) $layer->versions()->max('number') + 1, 'status' => 'waiting', 'file_name' => mb_substr($file->getClientOriginalName(), 0, 240),
            'file_hash' => hash_file('sha256', $file->getRealPath()), 'created_by' => $user->getKey(), 'fields' => ['format' => $isKml ? 'kml' : 'geojson'],
        ]);
        $version->file_path = TenantFiles::store($file, 'map-layers');
        $version->save();
        if ($file->getSize() > config('map.limits.upload_direct_mb') * 1_000_000) {
            ImportMapLayer::dispatch($version->id);

            return;
        }
        try {
            $this->process($version);
        } catch (Throwable $e) {
            // Kept in the version, so the page shows it beside the file.
            $e instanceof RuntimeException || report($e);
        }
    }

    /** @return iterable<array<string, mixed>|BadShape> */
    private function shapes(string $path, MapLayerVersion $version, ?string $nameField): iterable
    {
        $isKml = ($version->fields['format'] ?? '') === 'kml';
        [$size, $shown] = [max(1, filesize($path)), microtime(true)];
        foreach ($isKml ? KmlFile::features($path) : GeoJsonFile::features($path) as $position => $feature) {
            if (! $isKml && microtime(true) - $shown > 1) {
                $version->fill(['progress' => min(99, (int) ($position * 100 / $size))])->save();
                $shown = microtime(true);
            }
            if ($feature instanceof BadShape) {
                yield $feature;

                continue;
            }
            $properties = self::properties($feature['properties'] ?? null);
            yield [
                'geometry' => $feature['geometry'] ?? null, 'source_id' => is_scalar($feature['id'] ?? null) ? (string) $feature['id'] : null, 'properties' => $properties,
                'name' => $properties[$nameField ?? 'name'] ?? null, 'max_from' => 0,
            ];
        }
    }

    /** Text and numbers only, not too many and not too long. They are shown as text, never as HTML. */
    private static function properties(mixed $given): array
    {
        $kept = [];
        foreach (is_array($given) ? $given : [] as $key => $value) {
            if (count($kept) < 40 && is_scalar($value) && $value !== '') {
                $kept[mb_substr((string) $key, 0, 100)] = is_string($value) ? mb_substr($value, 0, 1000) : $value;
            }
        }

        return $kept;
    }

    private function nameShapes(MapLayer $layer): void
    {
        $field = $layer->name_field;
        $path = '$.'.json_encode((string) $field, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('map_features')->where('map_layer_version_id', $layer->current_version_id)
            ->update(['name' => $field === null ? null : DB::raw('LEFT(JSON_UNQUOTE(JSON_EXTRACT(properties, '.DB::getPdo()->quote($path).')), 255)')]);
    }

    private function requireSource(MapLayer $layer): void
    {
        $missing = array_filter(self::NEEDED, fn (string $field) => trim((string) $layer->{$field}) === '', ARRAY_FILTER_USE_KEY);
        $missing === [] || throw ValidationException::withMessages(array_map(fn (string $what) => ["A layer can only be published with {$what}."], $missing));
    }

    private function status(User $user, MapLayer $layer, string $ability, \Closure $next): MapLayer
    {
        return ProjectTransaction::run($user, $layer->project()->firstOrFail(), $ability, function ($project, MapLayer $layer) use ($next) {
            $old = $layer->status;
            $layer->forceFill(['status' => $next($layer)])->save();
            $this->activity->log('map', 'layer_'.($old === 'archived' ? 'restored' : $layer->status), "Map layer {$layer->name}: {$layer->status}", $layer, ['status' => $old], ['status' => $layer->status]);

            return $layer;
        }, $layer);
    }
}
