<?php

namespace App\Services\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\SamplingMethod;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;
use App\Support\Projects\Boundary;
use App\Support\Sampling\Density;
use App\Support\Sampling\Generator;
use App\Support\Sampling\Projection;
use App\Support\Sites\Coordinate;
use Illuminate\Support\Collection;

/** What the map and the density table of a plan show, and what is worth a warning about a place. */
class PlanMap
{
    /** An existing site this close to a point can be used instead of it. */
    public const NEAR_SITE_M = 100;

    private const GAPS = 5;

    /** @return array<string, mixed> */
    public function of(SamplingPlan $plan): array
    {
        $plan->loadMissing(['strata', 'exclusions']);
        $points = $plan->points()->with('samplingSite:id,organization_id,site_code,site_name')->orderBy('id')->get();
        $near = $this->nearSites($plan, $points);

        return [
            'area' => $plan->area, 'line' => $plan->method === SamplingMethod::Line ? $plan->line : null,
            'exclusions' => $plan->exclusions->map->only(['id', 'name', 'reason', 'geometry'])->all(),
            'strata' => $plan->strata->map->only(['id', 'name', 'geometry'])->all(),
            'grid' => $this->gridLines($plan),
            'points' => $points->map(fn (SamplingPlanPoint $p) => [
                'id' => $p->id, 'label' => $p->label, 'latitude' => (float) $p->latitude, 'longitude' => (float) $p->longitude, 'stratum' => $p->stratum, 'status' => $p->status->value,
                'moved_from' => $p->moved() ? [(float) $p->original_latitude, (float) $p->original_longitude] : null, 'is_background' => $p->is_background, 'has_site' => $p->sampling_site_id !== null, 'near_site' => isset($near[$p->id]),
            ])->all(),
            'density' => $this->density($plan, $points),
        ];
    }

    /** @param  Collection<int, SamplingPlanPoint>|null  $points  @return array<string, mixed> */
    public function density(SamplingPlan $plan, ?Collection $points = null): array
    {
        $plan->loadMissing(['strata', 'exclusions']);
        $used = ($points ?? $plan->points()->get())->whereIn('status', PlanPointStatus::used())->values();
        $line = $plan->method === SamplingMethod::Line ? $plan->line : null;
        $shapes = array_values(array_filter([$plan->area, $line]));
        $empty = ['points' => $used->count(), 'per_km2' => null, 'km2_per_point' => null, 'nearest' => null, 'area' => null, 'line_km' => null, 'per_km' => null, 'strata' => [], 'gaps' => [], 'projection' => null, 'warnings' => []];
        if ($shapes === []) {
            if ($used->count() < 2) {
                return $empty;
            }
            // A manual plan without an area: only the distances are known.
            $shapes = [['type' => 'LineString', 'coordinates' => $used->map(fn (SamplingPlanPoint $p) => [(float) $p->longitude, (float) $p->latitude])->all()]];
        }

        $projection = Projection::around($shapes);
        $places = $used->map(fn (SamplingPlanPoint $p) => $projection->forward((float) $p->longitude, (float) $p->latitude))->all();
        if ($plan->area === null && $line === null) {
            return [...$empty, ...Density::measure($places, null), 'projection' => self::name($projection)];
        }

        // Nothing is generated here, so the number of points does not matter.
        $input = PlanGeneration::input($plan, []);
        $check = Generator::check($input);
        $regions = $plan->area === null ? [] : Generator::regions($input);
        $usable = $regions['usable'] ?? null;
        $gaps = $usable === null || $line !== null ? [] : Density::gaps($usable, $places, self::GAPS);
        $byStratum = $used->countBy('stratum');

        return [
            ...$empty, ...Density::measure($places, $line === null ? $usable?->area() : null),
            'area' => $check['area'], 'line_km' => $check['line_km'], 'per_km' => $line === null ? null : $used->count() / $check['line_km'],
            'strata' => array_map(function (array $stratum) use ($byStratum) {
                $count = $byStratum[$stratum['name']] ?? 0;

                return ['name' => $stratum['name'], 'area_km2' => $stratum['area_km2'], 'share' => $stratum['share'], 'points' => $count, 'per_km2' => $stratum['area_km2'] > 0 ? $count / $stratum['area_km2'] : null];
            }, $check['strata']),
            'gaps' => array_map(function (array $gap) use ($projection) {
                [$longitude, $latitude] = $projection->inverse($gap['x'], $gap['y']);

                return ['latitude' => (float) Coordinate::format($latitude), 'longitude' => (float) Coordinate::format($longitude), ...array_diff_key($gap, ['x' => 0, 'y' => 0])];
            }, $gaps),
            'projection' => self::name($projection), 'warnings' => $check['warnings'],
        ];
    }

    /**
     * What is worth knowing about a place that was moved or added. The person decides.
     *
     * @param  string|null  $suggested  The stratum the point was suggested in
     * @return array{stratum: ?string, warnings: list<array{code: string, message: string}>}
     */
    public function place(SamplingPlan $plan, float $latitude, float $longitude, ?string $suggested = null): array
    {
        $plan->loadMissing(['strata', 'exclusions']);
        $stratum = $plan->method === SamplingMethod::Stratified ? Generator::stratumAt($plan->strata->map->only(['name', 'geometry'])->all(), $longitude, $latitude) : null;
        $warnings = [];
        if ($plan->area !== null && ! Boundary::covers($plan->area, $longitude, $latitude)) {
            $warnings[] = ['code' => 'outside_area', 'message' => 'This place is outside the area of the plan.'];
        }
        foreach ($plan->exclusions as $zone) {
            Boundary::covers($zone->geometry, $longitude, $latitude) && $warnings[] = ['code' => 'excluded', 'message' => "This place is in the exclusion zone {$zone->name} (".strtolower($zone->reason->label()).').'];
        }
        if ($plan->method === SamplingMethod::Stratified && ($stratum === null || ($suggested !== null && $stratum !== $suggested))) {
            $warnings[] = ['code' => 'other_stratum', 'message' => $stratum === null ? 'This place is in no stratum.' : "This place is in the stratum {$stratum}, not in {$suggested}."];
        }

        return ['stratum' => $stratum, 'warnings' => $warnings];
    }

    /**
     * The nearest existing site of each point that has none, when it is close.
     *
     * @param  Collection<int, SamplingPlanPoint>  $points
     * @return array<int, array{id: int, site_code: string, site_name: string, distance_m: float}>
     */
    public function nearSites(SamplingPlan $plan, Collection $points): array
    {
        $open = $points->whereNull('sampling_site_id')->whereIn('status', PlanPointStatus::used());
        if ($open->isEmpty()) {
            return [];
        }
        $rows = [];
        foreach (SamplingSite::query()->where('project_id', $plan->project_id)->current()->get(['id', 'site_code', 'site_name', 'latitude', 'longitude']) as $site) {
            $rows[(int) floor((float) $site->latitude * 1000)][] = $site; // rows of 111 m
        }
        $near = [];
        foreach ($open as $point) {
            $row = (int) floor((float) $point->latitude * 1000);
            foreach ([...($rows[$row - 1] ?? []), ...($rows[$row] ?? []), ...($rows[$row + 1] ?? [])] as $site) {
                $distance = Coordinate::metres($point->latitude, $point->longitude, $site->latitude, $site->longitude);
                if ($distance <= self::NEAR_SITE_M && $distance < ($near[$point->id]['distance_m'] ?? INF)) {
                    $near[$point->id] = ['id' => $site->id, 'site_code' => $site->site_code, 'site_name' => $site->site_name, 'distance_m' => round($distance, 1)];
                }
            }
        }

        return $near;
    }

    private function gridLines(SamplingPlan $plan): ?array
    {
        $run = $plan->method === SamplingMethod::Grid ? $plan->pointsRun()->first() : null;

        return $run === null ? null : Generator::gridLines($run->input, (float) $run->summary['spacing']);
    }

    /** @return array{name: string, longitude: float, latitude: float} */
    private static function name(Projection $projection): array
    {
        return ['name' => Projection::NAME, 'longitude' => $projection->longitude, 'latitude' => $projection->latitude];
    }
}
