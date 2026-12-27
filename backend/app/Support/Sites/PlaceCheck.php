<?php

namespace App\Support\Sites;

use App\Models\Project;
use App\Models\SamplingSite;
use App\Support\Projects\Boundary;
use Illuminate\Support\Collection;

/** What looks wrong about the coordinates of a site. Warnings only: the person decides, and nothing is changed for them. */
final class PlaceCheck
{
    public const NEAR_M = 10;

    private readonly ?array $boundary;

    /** @var Collection<int, SamplingSite> Sites that are not archived */
    private readonly Collection $sites;

    public function __construct(Project $project)
    {
        $this->boundary = $project->studyArea()->first()?->boundary;
        $this->sites = $project->samplingSites()->current()->get(['id', 'organization_id', 'project_id', 'site_code', 'site_name', 'latitude', 'longitude']);
    }

    /** From now on the site counts as a neighbour too, e.g. while a file is imported. */
    public function add(SamplingSite $site): void
    {
        $this->sites->push($site);
    }

    /**
     * @param  string  $latitude  Decimal degrees
     * @return list<array{code: string, message: string, sites?: list<array<string, mixed>>}>
     */
    public function warnings(string $latitude, string $longitude, ?int $exceptId = null): array
    {
        $warnings = [];
        [$lat, $lng] = [(float) $latitude, (float) $longitude];

        if ($lat === 0.0 && $lng === 0.0) {
            $warnings[] = ['code' => 'zero', 'message' => '0, 0 is a place in the Atlantic Ocean. It often means that the coordinates are missing.'];
        }
        if ($this->boundary !== null && ! Boundary::covers($this->boundary, $lng, $lat)) {
            $warnings[] = ['code' => 'outside_area', 'message' => 'This place is outside the study area of the project.'];
            abs($lng) <= 90 && Boundary::covers($this->boundary, $lat, $lng) && $warnings[] = [
                'code' => 'swapped', 'message' => 'Latitude and longitude may be the wrong way round: with the two exchanged, the place is inside the study area.',
            ];
        }
        $near = $this->near($lat, $lng, $exceptId);
        if ($near !== []) {
            $names = implode(', ', array_map(fn (array $site) => ($site['site_code'] ?? 'a row of this file')." ({$site['distance_m']} m)", array_slice($near, 0, 3)));
            $warnings[] = ['code' => 'nearby', 'message' => 'Another site is within '.self::NEAR_M." m: {$names}.", 'sites' => $near];
        }

        return $warnings;
    }

    /** @return list<array{id: int|null, site_code: string|null, site_name: string, distance_m: float}> */
    private function near(float $lat, float $lng, ?int $exceptId): array
    {
        $near = [];
        foreach ($this->sites as $site) {
            // 0.0002 degrees of latitude are 22 m: most sites need no exact distance.
            if (abs((float) $site->latitude - $lat) > 0.0002 || ($exceptId !== null && $site->id === $exceptId)) {
                continue;
            }
            $distance = Coordinate::metres($lat, $lng, $site->latitude, $site->longitude);
            $distance <= self::NEAR_M && $near[] = ['id' => $site->id, 'site_code' => $site->site_code, 'site_name' => $site->site_name, 'distance_m' => round($distance, 1)];
        }
        usort($near, fn (array $a, array $b) => $a['distance_m'] <=> $b['distance_m']);

        return $near;
    }
}
