<?php

namespace App\Services\Map;

use App\Models\Sample;
use App\Models\SamplingSite;
use Illuminate\Database\Eloquent\Builder;

/** Sites for the map: single ones, or groups counted by the database, so the browser never gets more than it can show. */
class SiteMarkers
{
    /** Width of a group on the screen. */
    private const CELL_PX = 64;

    /** The map goes no closer: here every group has to be spread out. */
    private const MAX_ZOOM = 19;

    /** @var Builder<Sample>|null */
    private ?Builder $samples = null;

    /** Members sent with a group of sites at one place. */
    private const SAME_PLACE = 100;

    /**
     * @param  Builder<SamplingSite>  $rows  Visible to the person, filtered, inside the shown part of the map
     * @param  Builder<Sample>|null  $samples  Those counted at each site; NULL when the person may not see samples
     * @return array{total: int, shown: int, truncated: bool, sites: list<array<string, mixed>>, clusters: list<array<string, mixed>>}
     */
    public function of(Builder $rows, int $zoom, float $latitude, bool $group, ?Builder $samples = null): array
    {
        $this->samples = $samples;
        $rows = $rows->reorder();
        if (! $group) {
            $limit = config('map.limits.markers');
            $total = (clone $rows)->count();
            $sites = $this->details((clone $rows)->orderBy('sampling_sites.id')->limit($limit));

            return ['total' => $total, 'shown' => count($sites), 'truncated' => $total > count($sites), 'sites' => $sites, 'clusters' => []];
        }

        $width = self::CELL_PX * 360 / (256 * 2 ** $zoom);
        $height = $width * max(0.05, cos(deg2rad($latitude))); // about square on the screen
        $cells = (clone $rows)->toBase()->select([])
            ->selectRaw('COUNT(*) AS n, MIN(sampling_sites.id) AS first_id, AVG(latitude) AS lat, AVG(longitude) AS lng, MIN(latitude) AS south, MAX(latitude) AS north, MIN(longitude) AS west, MAX(longitude) AS east')
            ->selectRaw('FLOOR(longitude / ?) AS cell_x, FLOOR(latitude / ?) AS cell_y', [$width, $height])
            ->groupBy('cell_x', 'cell_y')->get();

        $clusters = [];
        foreach ($cells->where('n', '>', 1) as $cell) {
            // They cannot be pulled apart by zooming in: the map spreads them out instead.
            $same = $zoom >= self::MAX_ZOOM || $cell->north - $cell->south < 1e-5 && $cell->east - $cell->west < 1e-5;
            $clusters[] = [
                'count' => (int) $cell->n, 'latitude' => (float) $cell->lat, 'longitude' => (float) $cell->lng,
                'bounds' => [(float) $cell->west, (float) $cell->south, (float) $cell->east, (float) $cell->north],
                'sites' => $same ? $this->details((clone $rows)->whereBetween('latitude', [$cell->south, $cell->north])->whereBetween('longitude', [$cell->west, $cell->east])->orderBy('sampling_sites.id')->limit(self::SAME_PLACE)) : null,
            ];
        }
        $single = $cells->where('n', 1)->pluck('first_id');
        $total = (int) $cells->sum('n');

        return ['total' => $total, 'shown' => $total, 'truncated' => false, 'sites' => $single->isEmpty() ? [] : $this->details((clone $rows)->whereIn('sampling_sites.id', $single)), 'clusters' => $clusters];
    }

    /** @return list<array<string, mixed>> */
    private function details(Builder $rows): array
    {
        $sites = $rows->with(['cover:id,attachable_type,attachable_id,description', 'project:id,organization_id,name'])
            ->get(['id', 'organization_id', 'project_id', 'site_code', 'site_name', 'site_type', 'site_status', 'latitude', 'longitude']);
        $counts = $this->samples === null ? null : (clone $this->samples)->whereIn('sampling_site_id', $sites->modelKeys())->toBase()->selectRaw('sampling_site_id, COUNT(*) AS n')->groupBy('sampling_site_id')->pluck('n', 'sampling_site_id');

        return $sites->map(fn (SamplingSite $site) => [
                'id' => $site->id, 'site_code' => $site->site_code, 'site_name' => $site->site_name, 'site_type' => $site->site_type->value, 'site_status' => $site->site_status->value,
                'latitude' => (float) $site->latitude, 'longitude' => (float) $site->longitude, 'project' => $site->project->only(['id', 'name']),
                'samples_count' => $counts === null ? null : (int) ($counts[$site->id] ?? 0),
                'cover' => $site->cover === null ? null : ['id' => $site->cover->id, 'caption' => $site->cover->description],
            ])->all();
    }
}
