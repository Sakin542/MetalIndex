<?php

namespace App\Support\Spatial;

use App\Enums\SampleType;
use App\Enums\SpatialKind;
use App\Exceptions\ApiException;
use App\Support\Projects\Boundary;
use Illuminate\Validation\Rule;

/** The settings of each kind of analysis: their rules, their defaults, and what the calculation gets (spatial/worker.py). */
final class AnalysisSettings
{
    /** Values between sites are estimated only where the sampled thing fills the area. In a river they would spread over land. */
    public const SURFACES = [SampleType::Groundwater, SampleType::Soil];

    private const WEIGHTS = ['type' => 'distance', 'distance' => null, 'neighbours' => 8];

    private const SURFACE = [
        'method' => 'idw', 'idw' => ['power' => 2, 'neighbours' => 12, 'radius' => null],
        'kriging' => ['model' => 'spherical', 'neighbours' => 16, 'auto' => true, 'nugget' => null, 'sill' => null, 'range' => null, 'lags' => 12],
        'log' => false, 'extrapolate' => false, 'cell' => null, 'max_distance' => null, 'limit' => null,
    ];

    /** @return array<string, mixed> */
    public static function defaults(SpatialKind $kind): array
    {
        return match ($kind) {
            SpatialKind::Distribution => ['classes' => 'quantile', 'class_count' => 5, 'weights' => self::WEIGHTS, 'limit' => null],
            SpatialKind::Heatmap => ['radius' => 1000, 'weight' => 'none', 'cell' => null],
            SpatialKind::Hotspots => ['statistic' => 'gi', 'weights' => self::WEIGHTS, 'permutations' => 999, 'significance' => 0.05, 'fdr' => true, 'limit' => null],
            SpatialKind::Buffers => ['around' => 'industrial', 'site_ids' => [], 'shape' => null, 'rings' => [500, 1000, 2000], 'merged' => true, 'land_use' => true, 'limit' => null],
            SpatialKind::Distance => ['targets' => ['industrial', 'river', 'road', 'lake', 'farmland'], 'search' => 25000],
            SpatialKind::Interpolation => self::SURFACE,
            SpatialKind::Contours => [...self::SURFACE, 'contours' => ['levels' => 'auto', 'interval' => null, 'filled' => false, 'smoothing' => 0]],
            SpatialKind::Zones => [...self::SURFACE, 'surface' => true],
        };
    }

    /** @return array<string, list<mixed>> */
    public static function rules(SpatialKind $kind): array
    {
        $allowed = array_keys(self::defaults($kind));
        $rules = ['settings' => ['present', 'array:'.implode(',', $allowed)]];
        $layer = 'regex:/^([a-z]{1,20}|layer:\d{1,18})$/D';
        $own = [
            'classes' => ['classes' => [Rule::in(['equal', 'quantile', 'natural', 'limits'])]],
            'class_count' => ['class_count' => ['integer', 'between:2,9']],
            'radius' => ['radius' => ['numeric', 'between:10,100000']],
            'weight' => ['weight' => [Rule::in(['none', 'value'])]],
            'cell' => ['cell' => ['nullable', 'numeric', 'between:0.1,100000']],
            'statistic' => ['statistic' => [Rule::in(['gi', 'local_moran'])]],
            'weights' => ['weights' => ['array:type,distance,neighbours'], 'weights.type' => [Rule::in(['distance', 'neighbours'])], 'weights.distance' => ['nullable', 'numeric', 'between:1,1000000'], 'weights.neighbours' => ['integer', 'between:1,50']],
            'permutations' => ['permutations' => ['integer', Rule::in([99, 199, 499, 999, 4999, 9999])]],
            'significance' => ['significance' => ['numeric', Rule::in([0.1, 0.05, 0.01, 0.001])]],
            'fdr' => ['fdr' => ['boolean']],
            'around' => ['around' => ['string', $layer]],
            'site_ids' => ['site_ids' => ['array', 'list', 'max:200', 'required_if:settings.around,sites'], 'site_ids.*' => ['integer', 'distinct']],
            'shape' => ['shape' => ['nullable', 'array', 'required_if:settings.around,drawn']],
            'rings' => ['rings' => ['array', 'list', 'between:1,6'], 'rings.*' => ['numeric', 'between:10,50000', 'distinct']],
            'merged' => ['merged' => ['boolean']],
            'land_use' => ['land_use' => ['boolean']],
            'targets' => ['targets' => ['array', 'list', 'between:1,10'], 'targets.*' => ['string', 'distinct', $layer]],
            'search' => ['search' => ['numeric', 'between:100,50000']],
            'method' => ['method' => [Rule::in(['idw', 'kriging'])]],
            'idw' => ['idw' => ['array:power,neighbours,radius'], 'idw.power' => ['numeric', 'between:0.5,6'], 'idw.neighbours' => ['integer', 'between:1,100'], 'idw.radius' => ['nullable', 'numeric', 'between:1,1000000']],
            'kriging' => [
                'kriging' => ['array:model,neighbours,auto,nugget,sill,range,lags'], 'kriging.model' => [Rule::in(['spherical', 'exponential', 'gaussian'])], 'kriging.neighbours' => ['integer', 'between:4,40'], 'kriging.auto' => ['boolean'],
                'kriging.nugget' => ['nullable', 'numeric', 'min:0', 'required_if:settings.kriging.auto,false'], 'kriging.sill' => ['nullable', 'numeric', 'gt:settings.kriging.nugget', 'required_if:settings.kriging.auto,false'],
                'kriging.range' => ['nullable', 'numeric', 'between:1,10000000', 'required_if:settings.kriging.auto,false'], 'kriging.lags' => ['integer', 'between:4,30'],
            ],
            'log' => ['log' => ['boolean']],
            'extrapolate' => ['extrapolate' => ['boolean']],
            'max_distance' => ['max_distance' => ['nullable', 'numeric', 'between:1,1000000']],
            'surface' => ['surface' => ['boolean']],
            'contours' => [
                'contours' => ['array:levels,interval,filled,smoothing'], 'contours.levels' => [Rule::in(['auto', 'fixed', 'limits'])], 'contours.interval' => ['nullable', 'numeric', 'gt:0', 'required_if:settings.contours.levels,fixed'],
                'contours.filled' => ['boolean'], 'contours.smoothing' => ['numeric', 'between:0,5'],
            ],
            'limit' => [
                'limit' => ['nullable', 'array:from,ids,values,reason,source'], 'limit.from' => ['required_with:settings.limit', Rule::in(['standard', 'index', 'custom'])],
                'limit.ids' => ['array', 'list', 'max:8', 'required_if:settings.limit.from,standard'], 'limit.ids.*' => ['integer', 'distinct'],
                'limit.values' => ['array', 'list', 'max:8', 'required_if:settings.limit.from,custom'], 'limit.values.*' => ['numeric', 'distinct', 'between:-1000000,10000000'],
                'limit.reason' => ['nullable', 'string', 'max:500', 'required_if:settings.limit.from,custom'], 'limit.source' => ['nullable', 'string', 'max:500', 'required_if:settings.limit.from,custom'],
            ],
        ];
        foreach ($allowed as $key) {
            foreach ($own[$key] as $name => $list) {
                // "sometimes" would switch "required if" off.
                $needed = array_filter($list, fn (mixed $rule) => is_string($rule) && str_starts_with($rule, 'required')) !== [];
                $rules["settings.{$name}"] = $needed ? $list : ['sometimes', ...$list];
            }
        }

        return $rules;
    }

    /** Defaults for what is missing. Refuses what does not fit together. @param  array<string, mixed>  $given */
    public static function clean(SpatialKind $kind, array $given, SampleType $environment): array
    {
        $defaults = self::defaults($kind);
        $settings = [];
        foreach ($defaults as $key => $default) {
            $value = $given[$key] ?? $default;
            // One level deeper: weights, idw, kriging, contours.
            $settings[$key] = is_array($default) && ! array_is_list($default) ? [...$default, ...array_filter($value, fn ($v) => $v !== null)] : $value;
        }
        $settings = self::numbers($settings);
        if (isset($settings['rings'])) {
            sort($settings['rings']);
        }
        if (($settings['shape'] ?? null) !== null) {
            $settings['shape'] = $settings['around'] === 'drawn' ? Boundary::from($settings['shape'])->toArray() : null;
        }
        isset($settings['site_ids']) && $settings['around'] !== 'sites' && $settings['site_ids'] = [];
        $limit = $settings['limit'] ?? null;
        if ($limit !== null) {
            $keys = ['standard' => ['ids'], 'index' => [], 'custom' => ['values', 'reason', 'source']][$limit['from']];
            $settings['limit'] = ['from' => $limit['from'], ...array_intersect_key($limit, array_flip($keys))];
        }

        $needsLimit = $kind === SpatialKind::Zones || ($settings['classes'] ?? null) === 'limits' || ($settings['contours']['levels'] ?? null) === 'limits';
        $needsLimit && $limit === null && throw ApiException::unprocessable('Choose the limits first.', ['settings.limit' => ['Choose a limit from a standard, the classes of an index, or your own with a reason and a source.']]);
        $kind === SpatialKind::Hotspots && $settings['weights']['type'] === 'distance' && $settings['weights']['distance'] === null
            && throw ApiException::unprocessable('Set the distance first.', ['settings.weights.distance' => ['Set the distance within which sites are neighbours.']]);
        if ($kind->hasSurface() && ($settings['surface'] ?? true) && ! in_array($environment, self::SURFACES, true)) {
            throw ApiException::unprocessable('Values between the sites cannot be estimated here.', ['settings' => [
                "Results for {$environment->label()} belong to a river, canal or other narrow place. An estimate would spread them over the land in between. ".($kind === SpatialKind::Zones ? 'Use zones with measured sites only.' : 'Use the spatial distribution instead.'),
            ]]);
        }

        return $settings;
    }

    /** The map layers without which there is no result. @param  array<string, mixed>  $settings  @return list<string> */
    public static function layers(SpatialKind $kind, array $settings): array
    {
        return match ($kind) {
            SpatialKind::Buffers => in_array($settings['around'], ['sites', 'drawn'], true) ? [] : [$settings['around']],
            SpatialKind::Distance => $settings['targets'],
            default => [],
        };
    }

    /** What the result depends on besides the results of the project. @param  array<string, mixed>  $settings  @return list<string> */
    public static function dependsOn(SpatialKind $kind, array $settings): array
    {
        $surface = $kind->hasSurface() && ($settings['surface'] ?? true);
        $layers = [...self::layers($kind, $settings), ...(($settings['land_use'] ?? false) ? ['land_use'] : []), ...($kind === SpatialKind::Zones && $surface ? ['admin_district', 'admin_upazila'] : [])];

        return [
            ...($surface ? ['area'] : []),
            ...array_map(fn (string $key) => str_starts_with($key, 'layer:') ? $key : 'system:'.SpatialLayerKeys::code($key), $layers),
            ...array_map(fn (int $id) => "limit:{$id}", $settings['limit']['ids'] ?? []),
        ];
    }

    /** A form may send "2" for 2. */
    private static function numbers(array $settings): array
    {
        array_walk_recursive($settings, function (mixed &$value, int|string $key) {
            in_array($key, ['reason', 'source'], true) || ! is_string($value) || ! is_numeric($value) || $value += 0;
        });

        return $settings;
    }
}
