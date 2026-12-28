<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;

/**
 * Lambert azimuthal equal-area projection on the WGS 84 ellipsoid (EPSG method 9820), centred
 * on the area of a plan. Areas are exact. Lengths are wrong by at most 0.1 % up to 500 km
 * from the centre (0.02 % up to 250 km), so that is the limit.
 *
 * Formulas: IOGP Guidance Note 7-2; Snyder, Map Projections: A Working Manual (1987), chapter 24.
 */
final class Projection
{
    public const NAME = 'Lambert azimuthal equal-area on WGS 84';

    public const LIMIT_M = 500_000;

    private const WARN_M = 250_000;

    private const A = 6378137.0;

    private const E2 = 0.0066943799901413165;

    /** A straight line in longitude and latitude is a curve here. Every piece of it stays within about 30 cm. */
    private const PIECE_DEGREES = 0.05;

    private readonly float $q;

    private readonly float $radius;

    private readonly float $sin;

    private readonly float $cos;

    private readonly float $d;

    private float $farthest = 0.0;

    public function __construct(public readonly float $longitude, public readonly float $latitude)
    {
        $this->q = self::q(1.0);
        $this->radius = self::A * sqrt($this->q / 2);
        $s = sin(deg2rad($latitude));
        $this->sin = self::q($s) / $this->q;
        $this->cos = sqrt(1 - $this->sin ** 2);
        $this->d = self::A * cos(deg2rad($latitude)) / sqrt(1 - self::E2 * $s ** 2) / ($this->radius * $this->cos);
    }

    /**
     * Centred on the middle of all these geometries.
     *
     * @param  list<array{type: string, coordinates: array<mixed>}>  $geometries
     */
    public static function around(array $geometries): self
    {
        $places = array_merge(...array_map(fn (array $g) => array_merge(...self::paths($g)), $geometries));
        [$lngs, $lats] = [array_column($places, 0), array_column($places, 1)];
        $middle = [round((min($lngs) + max($lngs)) / 2, 4), round((min($lats) + max($lats)) / 2, 4)];
        abs($middle[1]) <= 85 || throw ApiException::unprocessable('Areas next to a pole cannot be planned here.');

        $projection = new self(...$middle);
        foreach ($places as [$lng, $lat]) {
            $projection->farthest = max($projection->farthest, abs($lng - $middle[0]) > 90 ? INF : hypot(...$projection->forward($lng, $lat)));
        }
        $projection->farthest <= self::LIMIT_M || throw ApiException::unprocessable('This area is too large, or lies on both sides of the 180° meridian: every corner must be within 500 km of the middle, or lengths would be wrong by more than 0.1 %. Split it into several plans.');

        return $projection;
    }

    public function warning(): ?string
    {
        return $this->farthest > self::WARN_M ? 'This is a large area: some corners are more than 250 km from its middle, so lengths can be wrong by up to 0.1 %. Areas stay exact.' : null;
    }

    /** @return array{float, float} Metres east and north of the centre */
    public function forward(float $longitude, float $latitude): array
    {
        $sin = self::q(sin(deg2rad($latitude))) / $this->q;
        $cos = sqrt(max(0, 1 - $sin ** 2));
        $turn = deg2rad($longitude - $this->longitude);
        $b = $this->radius * sqrt(2 / (1 + $this->sin * $sin + $this->cos * $cos * cos($turn)));

        return [$b * $this->d * $cos * sin($turn), $b / $this->d * ($this->cos * $sin - $this->sin * $cos * cos($turn))];
    }

    /** @return array{float, float} Longitude and latitude */
    public function inverse(float $x, float $y): array
    {
        $rho = hypot($x / $this->d, $this->d * $y);
        if ($rho < 1e-9) {
            return [$this->longitude, $this->latitude];
        }
        $c = 2 * asin($rho / (2 * $this->radius));
        $beta = asin(cos($c) * $this->sin + $this->d * $y * sin($c) * $this->cos / $rho);
        $turn = atan2($x * sin($c), $this->d * $rho * $this->cos * cos($c) - $this->d ** 2 * $y * $this->sin * sin($c));
        $e = self::E2;
        $latitude = $beta + ($e / 3 + 31 * $e ** 2 / 180 + 517 * $e ** 3 / 5040) * sin(2 * $beta)
            + (23 * $e ** 2 / 360 + 251 * $e ** 3 / 3780) * sin(4 * $beta) + 761 * $e ** 3 / 45360 * sin(6 * $beta);

        return [$this->longitude + rad2deg($turn), rad2deg($latitude)];
    }

    /** @param  array{type: string, coordinates: array<mixed>}  $geometry  @return list<list<list<array{float, float}>>> Polygon > ring > [x, y] */
    public function polygons(array $geometry, float $angle = 0.0): array
    {
        return array_map(fn (array $rings) => array_map(fn (array $ring) => $this->path($ring, $angle), $rings),
            $geometry['type'] === 'Polygon' ? [$geometry['coordinates']] : $geometry['coordinates']);
    }

    /** @param  array{type: string, coordinates: array<mixed>}  $geometry  @return list<list<array{float, float}>> */
    public function lines(array $geometry): array
    {
        return array_map(fn (array $path) => $this->path($path), self::paths($geometry));
    }

    /** With an angle the plane is turned, so that rows of a turned grid are horizontal. @return array{float, float} */
    public static function turn(float $x, float $y, float $degrees): array
    {
        if ($degrees === 0.0) {
            return [$x, $y];
        }
        [$sin, $cos] = [sin(deg2rad($degrees)), cos(deg2rad($degrees))];

        return [$x * $cos - $y * $sin, $x * $sin + $y * $cos];
    }

    /** @param  list<array{float, float}>  $path  @return list<array{float, float}> */
    private function path(array $path, float $angle = 0.0): array
    {
        $result = [];
        foreach ($path as $i => $to) {
            foreach ($i === 0 ? [$to] : self::pieces($path[$i - 1], $to) as [$lng, $lat]) {
                $result[] = self::turn(...$this->forward($lng, $lat), degrees: -$angle);
            }
        }

        return $result;
    }

    /** The same places in both directions, so two areas that share a border stay next to each other. */
    private static function pieces(array $from, array $to): array
    {
        $count = (int) max(1, ceil(max(abs($to[0] - $from[0]), abs($to[1] - $from[1])) / self::PIECE_DEGREES));
        if ($count === 1) {
            return [$to];
        }
        $reverse = $to < $from;
        [$a, $b] = $reverse ? [$to, $from] : [$from, $to];
        $places = [$b];
        for ($i = $count - 1; $i > 0; $i--) {
            array_unshift($places, [$a[0] + ($b[0] - $a[0]) * $i / $count, $a[1] + ($b[1] - $a[1]) * $i / $count]);
        }

        return $reverse ? [...array_slice(array_reverse($places), 1), $to] : $places;
    }

    /** @return list<list<array{float, float}>> */
    private static function paths(array $geometry): array
    {
        return match ($geometry['type']) {
            'LineString' => [$geometry['coordinates']],
            'Polygon', 'MultiLineString' => $geometry['coordinates'],
            'MultiPolygon' => array_merge(...$geometry['coordinates']),
        };
    }

    /** Snyder 3-12 */
    private static function q(float $sin): float
    {
        $e = sqrt(self::E2);

        return (1 - self::E2) * ($sin / (1 - self::E2 * $sin ** 2) - log((1 - $e * $sin) / (1 + $e * $sin)) / (2 * $e));
    }
}
