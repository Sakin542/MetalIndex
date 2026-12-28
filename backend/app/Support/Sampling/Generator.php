<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;
use App\Support\Projects\Boundary;
use App\Support\Sites\Coordinate;

/**
 * Makes the points of a plan from nothing but its saved input, so the same input always gives
 * the same points. Input and output are WGS 84; everything between is in metres (Projection).
 *
 * Input: method, settings (seed, count, …), area, line, exclusions (GeoJSON geometries) and
 * strata ([name, weight, geometry]).
 *
 * @phpstan-type Input array{method: string, settings: array<string, mixed>, area: ?array, line: ?array, exclusions: list<array>, strata: list<array{name: string, weight: ?float, geometry: array}>}
 */
final class Generator
{
    /** Saved with every run. Raise it with any change that gives other points for the same input. */
    public const VERSION = '1.0';

    public const MAX_POINTS = 5000;

    public const MAX_ATTEMPTS = 1_000_000;

    /** Rounding leaves slivers where areas share a border; below this part of the area nothing is reported. */
    private const SLIVER = 1e-5;

    /** @var array<string, array<string, Region>> */
    private array $regions = [];

    private readonly Projection $projection;

    private readonly SeededRandom $random;

    /** @param  Input  $input  @param  \Closure(float): void  $tick  Gets the part that is done; may throw to stop */
    private function __construct(private readonly array $input, private readonly \Closure $tick)
    {
        $all = array_values(array_filter([$input['area'], $input['line']]));
        $all !== [] || throw ApiException::unprocessable($input['method'] === 'line' ? 'Draw or upload the line first.' : 'Choose the area first.');
        $this->projection = Projection::around($all);
        $this->random = new SeededRandom((int) ($input['settings']['seed'] ?? 0));
    }

    /**
     * @param  Input  $input
     * @param  (\Closure(float): void)|null  $tick
     * @return array{points: list<array{longitude: float, latitude: float, stratum: ?string, reason: string}>, summary: array<string, mixed>}
     */
    public static function run(array $input, ?\Closure $tick = null): array
    {
        $self = new self($input, $tick ?? fn () => null);
        if ($input['method'] !== 'line') {
            $self->usable();
        }
        [$points, $summary] = match ($input['method']) {
            'grid' => $self->grid(),
            'random' => $self->spread(),
            'stratified' => $self->stratified(),
            'line' => $self->line(),
        };
        count($points) <= self::MAX_POINTS || throw ApiException::unprocessable('This gives '.number_format(count($points)).' points. A plan can have '.number_format(self::MAX_POINTS).' at most.');

        return ['points' => $points, 'summary' => ['version' => self::VERSION, 'projection' => $self->describeProjection(), 'notes' => [], ...$summary]];
    }

    /** What is known before any point is made: areas, strata, and the number of points to expect. @param  Input  $input  @return array<string, mixed> */
    public static function check(array $input): array
    {
        $self = new self($input, fn () => null);
        $strata = $self->strata();
        $regions = $input['area'] === null ? [] : $self->turned(0.0);
        $km2 = fn (string $name) => isset($regions[$name]) ? $regions[$name]->area() / 1e6 : 0.0;
        $sliver = $km2('total') * self::SLIVER;
        $shape = fn (string $name) => $km2($name) > $sliver ? $regions[$name]->geojson($self->projection) : null;
        $empty = array_column(array_filter($strata, fn (array $s) => $s['area_km2'] <= $sliver), 'name');

        return [
            'projection' => $self->describeProjection(),
            'area' => $input['area'] === null ? null : ['total_km2' => $km2('total'), 'excluded_km2' => $km2('excluded'), 'usable_km2' => $km2('usable')],
            'line_km' => $input['line'] === null ? null : (new Line($self->projection->lines($input['line'])))->length() / 1000,
            'strata' => $strata,
            'overlap_km2' => $km2('overlap') > $sliver ? $km2('overlap') : 0.0,
            'uncovered_km2' => $km2('uncovered') > $sliver ? $km2('uncovered') : 0.0,
            'overlap' => $shape('overlap'),
            'uncovered' => $shape('uncovered'),
            'warnings' => array_values(array_filter([
                $self->projection->warning(),
                $empty === [] ? null : 'No point can be placed in: '.implode(', ', $empty).'. It lies outside the area or inside an exclusion zone, so it gets no points.',
            ])),
        ];
    }

    /** total, excluded, usable, overlap, uncovered and s0, s1, … (the usable part of each stratum). @param  Input  $input  @return array<string, Region> */
    public static function regions(array $input): array
    {
        return (new self($input, fn () => null))->turned(0.0);
    }

    /** The grid of a run as lines for the map. @param  Input  $input  @return array{type: string, coordinates: list<mixed>}|null */
    public static function gridLines(array $input, float $spacing): ?array
    {
        if ($input['method'] !== 'grid') {
            return null;
        }
        $self = new self($input, fn () => null);
        $settings = $input['settings'];
        $shift = $self->shift($settings);
        $height = $settings['pattern'] === 'triangular' ? sqrt(3) / 2 : 1;
        $origin = $self->start(0.0);
        // Where the shifted grid has a point, in the plane that is not turned.
        [$dx, $dy] = Projection::turn($shift[0] * $spacing, $shift[1] * $spacing * $height, (float) $settings['rotation']);
        $base = [$origin[0] + $dx, $origin[1] + $dy];
        $lines = [];
        foreach ($settings['pattern'] === 'triangular' ? [0, 60, 120] : [0, 90] as $direction) {
            $angle = (float) $settings['rotation'] + $direction;
            $grid = new Grid($settings['pattern'], Projection::turn(...$base, degrees: -$angle));
            foreach ($grid->rows($self->turned($angle)['usable'], $spacing) as [$from, $to, $y]) {
                $pieces = max(1, (int) ceil(($to - $from) / 20000)); // straight in the plane, not quite on the map
                $lines[] = array_map(fn (int $i) => $self->place($from + ($to - $from) * $i / $pieces, $y, $angle), range(0, $pieces));
            }
        }

        return ['type' => 'MultiLineString', 'coordinates' => $lines];
    }

    /** The first stratum that covers a place. @param  list<array{name: string, geometry: array}>  $strata */
    public static function stratumAt(array $strata, float $longitude, float $latitude): ?string
    {
        foreach ($strata as $stratum) {
            if (Boundary::covers($stratum['geometry'], $longitude, $latitude)) {
                return $stratum['name'];
            }
        }

        return null;
    }

    /** @return array{list<array>, array<string, mixed>} */
    private function grid(): array
    {
        $settings = $this->input['settings'];
        $angle = (float) $settings['rotation'];
        $region = $this->turned($angle)['usable'];
        $grid = new Grid($settings['pattern'], $this->start($angle), $this->shift($settings));
        $spacing = $settings['by'] === 'count' ? $grid->forCount($region, (int) $settings['count'])[0] : (float) $settings['spacing'];

        $points = [];
        $row = 0;
        $lastY = null;
        foreach ($grid->points($region, $spacing) as [$x, $y]) {
            $y === $lastY || $row++;
            $lastY = $y;
            $place = $this->place($x, $y, $angle);
            $this->allowed($place) && $points[] = $this->point($place, null, "Row {$row} of the {$settings['pattern']} grid");
        }
        $points !== [] || throw ApiException::unprocessable('No point of this grid lies in the usable area. Use a smaller spacing or another start.');

        return [$points, ['spacing' => $spacing]];
    }

    private function spread(): array
    {
        $count = (int) $this->input['settings']['count'];
        $attempts = $this->attempts($count);
        $limit = $attempts;
        $places = $this->scatter($this->usable(), $count, null, $this->taken(), $attempts, $limit, 0, $count);

        return [array_map(fn (array $p) => $this->point($p, null, 'Random place, every part of the area had the same chance'), $places), ['attempts' => $limit - $attempts]];
    }

    private function stratified(): array
    {
        $settings = $this->input['settings'];
        $count = (int) $settings['count'];
        $table = $this->strata();
        $attempts = $limit = $this->attempts($count);
        $taken = $this->taken();
        $points = [];
        foreach ($table as $i => &$stratum) {
            if ($stratum['points'] === 0) {
                continue;
            }
            if ($settings['placement'] === 'grid') {
                [$places, $stratum['spacing'], $stratum['rotation']] = $this->exactGrid($i, $stratum['name'], $stratum['points']);
                $reason = "Point of a {$settings['pattern']} grid in {$stratum['name']}";
            } else {
                $places = $this->scatter($this->turned(0.0)["s{$i}"], $stratum['points'], $stratum['name'], $taken, $attempts, $limit, count($points), $count);
                $reason = "Random place in {$stratum['name']}";
            }
            array_push($points, ...array_map(fn (array $p) => $this->point($p, $stratum['name'], $reason), $places));
            ($this->tick)(count($points) / $count);
        }

        return [$points, ['strata' => $table]];
    }

    /**
     * A grid with exactly this many points in one stratum. When a row enters the stratum all at
     * once a number can be impossible, e.g. 7 in a square; then the grid is turned degree by degree.
     *
     * @return array{list<array{float, float}>, float, float}
     */
    private function exactGrid(int $i, string $name, int $count): array
    {
        $settings = $this->input['settings'];
        $shift = $this->shift($settings, [0.381966, 0.236068]); // off centre: around the middle of a square points come in pairs
        for ($turn = 0; $turn < 45; $turn++) {
            $angle = (float) $settings['rotation'] + $turn;
            $region = $this->turned($angle)["s{$i}"];
            $grid = new Grid($settings['pattern'], shift: $shift);
            [$spacing, $found] = $grid->forCount($region, $count);
            if ($found === $count) {
                $places = array_filter(array_map(fn (array $p) => $this->place($p[0], $p[1], $angle), $grid->points($region, $spacing)), fn (array $p) => $this->allowed($p, $name));
                if (count($places) === $count) {
                    return [array_values($places), $spacing, $angle];
                }
            }
            ($this->tick)(0);
        }
        throw ApiException::unprocessable("No {$settings['pattern']} grid puts exactly {$count} points in {$name}. Change the number of points, or place them at random.");
    }

    private function line(): array
    {
        $this->input['line'] !== null || throw ApiException::unprocessable('Draw or upload the line first.');
        $settings = $this->input['settings'];
        $line = new Line($this->projection->lines($this->input['line']));
        $length = $line->length();
        $notes = [];
        $places = [];
        if ($settings['by'] === 'count') {
            $polygons = array_merge([], ...array_map($this->projection->polygons(...), array_filter([$this->input['area'], ...$this->input['exclusions']])));
            $part = $polygons === [] ? $line : $line->cut($polygons, fn (float $x, float $y) => $this->allowed($this->projection->inverse($x, $y)));
            $usable = $part->length();
            $usable > 0 || throw ApiException::unprocessable('There is no place left on this line: all of it is excluded or outside the area.');
            $count = (int) $settings['count'];
            $spacing = $count > 1 ? $usable / ($count - 1) : null;
            for ($i = 0; $i < $count; $i++) {
                $at = $count === 1 ? $usable / 2 : $i * $spacing;
                $places[] = [$this->place(...$part->at($at)), $at];
            }
            $usable < $length - 0.01 && $notes[] = 'Only '.number_format($usable / 1000, 2).' of '.number_format($length / 1000, 2).' km of the line can be used. Distances are measured along the usable parts.';
        } else {
            $spacing = (float) $settings['spacing'];
            $length / $spacing <= self::MAX_POINTS || Grid::tooMany($spacing);
            $left = 0;
            for ($at = (float) ($settings['offset'] ?? 0); $at <= $length + 1e-6; $at += $spacing) {
                $place = $this->place(...$line->at($at));
                $this->allowed($place) ? $places[] = [$place, $at] : $left++;
            }
            $left > 0 && $notes[] = $left.($left === 1 ? ' point was' : ' points were').' left out because they lie in an exclusion zone or outside the area.';
            $places !== [] || throw ApiException::unprocessable('No point of this line can be used. Use a smaller spacing, or check the start and the exclusion zones.');
        }

        return [array_map(fn (array $p) => $this->point($p[0], null, number_format($p[1] / 1000, 2).' km along the line'), $places), ['spacing' => $spacing, 'line_km' => $length / 1000, 'notes' => $notes]];
    }

    /**
     * Fair random places; one too close to another is thrown away and drawn again.
     *
     * @return list<array{float, float}>
     */
    private function scatter(Region $region, int $count, ?string $stratum, PointIndex $taken, int &$attempts, int $limit, int $before, int $total): array
    {
        $distance = (float) ($this->input['settings']['min_distance'] ?? 0);
        $places = [];
        while (count($places) < $count) {
            if ($attempts-- <= 0) {
                $placed = $before + count($places);
                throw ApiException::unprocessable("Only {$placed} of {$total} points could be placed".($distance > 0 ? ' at least '.number_format($distance).' m apart' : '').' in '.number_format($limit).' attempts'.($stratum === null ? '' : " (it stopped in {$stratum})").'. Use fewer points, a smaller distance or more attempts. No points were saved.');
            }
            $attempts % 1000 === 0 && ($this->tick)(($before + count($places)) / $total);
            [$x, $y] = $region->pick($this->random);
            if ($distance > 0 && ($nearest = $taken->nearest($x, $y)) !== null && $nearest < $distance) {
                continue;
            }
            $place = $this->place($x, $y);
            if ($this->allowed($place, $stratum)) {
                $places[] = $place;
                $distance > 0 && $taken->add($x, $y);
            }
        }

        return $places;
    }

    /** The table of the strata, with their points once there is a number to share. @return list<array<string, mixed>> */
    private function strata(): array
    {
        if ($this->input['strata'] === [] || $this->input['area'] === null) {
            return [];
        }
        $settings = $this->input['settings'];
        $regions = $this->turned(0.0);
        $areas = array_map(fn (int $i) => isset($regions["s{$i}"]) ? $regions["s{$i}"]->area() : 0.0, array_keys($this->input['strata']));
        $all = array_sum($areas);
        $used = array_filter($areas, fn (float $area) => $area > $all * self::SLIVER);
        $weights = array_map(fn (int $i) => match ($settings['share'] ?? 'area') {
            'equal' => 1.0, 'area' => $areas[$i], 'custom' => (float) ($this->input['strata'][$i]['weight'] ?? 0),
        }, array_keys($used));
        $count = (int) ($settings['count'] ?? 0);
        $shares = [];
        if ($count > 0 && $used !== []) {
            min($weights) > 0 || throw ApiException::unprocessable('Give every stratum a weight above 0.');
            $shares = array_combine(array_keys($used), Allocation::share($count, $weights, (int) ($settings['minimum'] ?? 0)));
        }
        $count === 0 || $used !== [] || throw ApiException::unprocessable('None of the strata lies in the usable area.');

        return array_map(function (array $stratum, int $i) use ($areas, $all, $shares) {
            $points = $shares[$i] ?? 0;

            return ['name' => $stratum['name'], 'area_km2' => $areas[$i] / 1e6, 'share' => $all > 0 ? $areas[$i] / $all : 0.0, 'points' => $points, 'per_km2' => $areas[$i] > 0 ? $points / ($areas[$i] / 1e6) : null];
        }, $this->input['strata'], array_keys($this->input['strata']));
    }

    /** The plane turned by an angle. A place with two strata belongs to the first of them. @return array<string, Region> */
    private function turned(float $angle): array
    {
        return $this->regions[(string) $angle] ??= Region::overlay([
            $this->projection->polygons($this->input['area'], $angle),
            array_merge([], ...array_map(fn (array $zone) => $this->projection->polygons($zone, $angle), $this->input['exclusions'])),
            ...array_map(fn (array $stratum) => $this->projection->polygons($stratum['geometry'], $angle), $this->input['strata']),
        ], function (array $in) {
            if (! $in[0]) {
                return [];
            }
            if ($in[1]) {
                return ['total', 'excluded'];
            }
            $strata = array_keys(array_filter(array_slice($in, 2)));

            return ['total', 'usable', ...match (true) {
                count($in) === 2 => [],
                $strata === [] => ['uncovered'],
                count($strata) > 1 => ["s{$strata[0]}", 'overlap'],
                default => ["s{$strata[0]}"],
            }];
        });
    }

    private function usable(): Region
    {
        $this->input['area'] !== null || throw ApiException::unprocessable('Choose the area first.');

        return $this->turned(0.0)['usable'] ?? throw ApiException::unprocessable('There is no place left for a point: exclusion zones cover the whole area.');
    }

    /** @param  array{float, float}  $place  Said on the saved coordinates, so rounding cannot put a point on the wrong side of a border */
    private function allowed(array $place, ?string $stratum = null): bool
    {
        return ($this->input['area'] === null || Boundary::covers($this->input['area'], ...$place))
            && array_filter($this->input['exclusions'], fn (array $zone) => Boundary::covers($zone, ...$place)) === []
            && ($stratum === null || self::stratumAt($this->input['strata'], ...$place) === $stratum);
    }

    /** @return array{float, float} Longitude and latitude, as they are saved */
    private function place(float $x, float $y, float $angle = 0.0): array
    {
        return array_map(fn (float $n) => (float) Coordinate::format($n), $this->projection->inverse(...Projection::turn($x, $y, $angle)));
    }

    /** @param  array{float, float}  $place */
    private function point(array $place, ?string $stratum, string $reason): array
    {
        return ['longitude' => $place[0], 'latitude' => $place[1], 'stratum' => $stratum, 'reason' => $reason];
    }

    /** Where a grid with a fixed start has a point. @return array{float, float} */
    private function start(float $angle): array
    {
        $start = $this->input['settings']['start'] === 'fixed' ? ($this->input['settings']['start_point'] ?? null) : null;

        return $start === null ? [0.0, 0.0] : Projection::turn(...$this->projection->forward((float) $start[0], (float) $start[1]), degrees: -$angle);
    }

    /** @param  array{float, float}  $fixed  @return array{float, float} */
    private function shift(array $settings, array $fixed = [0.0, 0.0]): array
    {
        return $settings['start'] === 'random' ? [$this->random->next(), $this->random->next()] : $fixed;
    }

    private function attempts(int $count): int
    {
        return (int) ($this->input['settings']['max_attempts'] ?? min(self::MAX_ATTEMPTS, max(10_000, 200 * $count)));
    }

    private function taken(): PointIndex
    {
        return new PointIndex(max(1.0, (float) ($this->input['settings']['min_distance'] ?? 0)));
    }

    /** @return array{name: string, longitude: float, latitude: float} */
    private function describeProjection(): array
    {
        return ['name' => Projection::NAME, 'longitude' => $this->projection->longitude, 'latitude' => $this->projection->latitude];
    }
}
