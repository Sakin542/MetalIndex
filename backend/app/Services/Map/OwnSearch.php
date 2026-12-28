<?php

namespace App\Services\Map;

use App\Models\MapLayer;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use App\Support\Map\CoordinateText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Search in what is stored here, while somebody types. Nothing leaves the application. */
class OwnSearch
{
    private const EACH = 6;

    private const LEVELS = ['admin_division' => 'Division', 'admin_district' => 'District', 'admin_upazila' => 'Upazila', 'admin_union' => 'Union'];

    public function __construct(private readonly LayerFeatures $features) {}

    /** @return array{coordinates: array<string, mixed>|null, sites: list<array<string, mixed>>, projects: list<array<string, mixed>>, areas: list<array<string, mixed>>, places: list<array<string, mixed>>} */
    public function find(User $user, string $text, ?Project $project, bool $sites): array
    {
        $text = trim($text);
        $empty = ['coordinates' => CoordinateText::read($text), 'sites' => [], 'projects' => [], 'areas' => [], 'places' => []];
        if ($empty['coordinates'] !== null || mb_strlen($text) < 2) {
            return $empty;
        }
        $like = '%'.addcslashes($text, '%_\\').'%';
        $any = fn (Builder $q, array $columns) => $q->where(fn (Builder $or) => array_map(fn (string $column) => $or->orWhereLike($column, $like), $columns));

        return [
            ...$empty,
            'sites' => ! $sites ? [] : SamplingSite::query()->visibleTo($user)->current()->when($project !== null, fn (Builder $q) => $q->where('project_id', $project->id))
                ->tap(fn (Builder $q) => $any($q, ['site_name', 'site_code', 'field_code']))->orderBy('site_name')->limit(self::EACH)->get(['id', 'site_name', 'site_code', 'latitude', 'longitude'])
                ->map(fn (SamplingSite $s) => ['id' => $s->id, 'name' => $s->site_name, 'detail' => $s->site_code, 'latitude' => (float) $s->latitude, 'longitude' => (float) $s->longitude])->all(),
            'projects' => Project::query()->visibleTo($user)->tap(fn (Builder $q) => $any($q, ['name', 'project_code']))->orderBy('name')->limit(self::EACH)->get(['id', 'name', 'project_code'])
                ->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'detail' => $p->project_code])->all(),
            'areas' => $this->areas($text, $like),
            'places' => $this->places($like, $text),
        ];
    }

    /** With the names of the areas around them, because many unions share a name. */
    private function areas(string $text, string $like): array
    {
        $versions = $this->features->areaVersions();
        if ($versions === []) {
            return [];
        }
        $levels = array_flip($versions);
        $rows = DB::table('map_features')->whereIn('map_layer_version_id', $versions)->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('name_bn', $like)->orWhere('code', $text))
            ->orderByRaw('name = ? DESC, size DESC', [$text])->limit(8)
            ->get(['id', 'map_layer_version_id', 'source_id', 'name', 'name_bn', 'code', 'parent_code', 'west', 'south', 'east', 'north']);

        return $rows->map(function (object $row) use ($levels, $versions) {
            $level = $levels[$row->map_layer_version_id];
            $around = array_filter([
                $row->parent_code !== null && strlen($row->parent_code) >= 8 ? [$versions['admin_upazila'] ?? 0, $row->parent_code] : null,
                $row->parent_code !== null && strlen($row->parent_code) >= 4 ? [$versions['admin_district'] ?? 0, substr($row->parent_code, 0, 4)] : null,
                $row->parent_code !== null && $row->parent_code !== 'BD' ? [$versions['admin_division'] ?? 0, substr($row->parent_code, 0, 2)] : null,
            ]);
            $names = array_map(fn (array $a) => DB::table('map_features')->where('map_layer_version_id', $a[0])->where('code', $a[1])->value('name'), $around);
            $key = substr($level, 6).':'.($level === 'admin_union' ? $row->source_id : $row->code);

            return ['id' => $key, 'name' => $row->name, 'name_bn' => $row->name_bn, 'detail' => implode(', ', array_filter([self::LEVELS[$level], ...$names])), 'bounds' => [$row->west, $row->south, $row->east, $row->north]];
        })->all();
    }

    private function places(string $like, string $text): array
    {
        $version = MapLayer::query()->whereNull('organization_id')->where('code', 'places')->where('status', 'published')->value('current_version_id');

        return $version === null ? [] : DB::table('map_features')->where('map_layer_version_id', $version)->whereLike('name', $like)->orderByRaw('name = ? DESC, from_zoom, CHAR_LENGTH(name)', [$text])->limit(self::EACH)
            ->selectRaw('id, name, source_class, ST_Latitude(geom) AS lat, ST_Longitude(geom) AS lng')->get()
            ->map(fn (object $p) => ['id' => $p->id, 'name' => $p->name, 'detail' => ucfirst(str_replace('_', ' ', (string) $p->source_class)), 'latitude' => (float) $p->lat, 'longitude' => (float) $p->lng])->all();
    }
}
