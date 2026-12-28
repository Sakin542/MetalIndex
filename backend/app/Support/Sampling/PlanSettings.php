<?php

namespace App\Support\Sampling;

use App\Enums\SamplingMethod;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The settings of each method. A draft may leave them open; complete() fills in the
 * defaults and says what is still missing before points are made. What it returns is saved,
 * so nothing about a run is only implied.
 */
final class PlanSettings
{
    /** @return array<string, list<mixed>> Prefix: "settings." */
    public static function rules(SamplingMethod $method): array
    {
        $count = ['nullable', 'integer', 'between:1,'.Generator::MAX_POINTS];
        $metres = ['nullable', 'numeric', 'between:1,500000'];
        $seed = ['seed' => ['nullable', 'integer', 'between:0,'.SeededRandom::MAX_SEED]];
        $grid = ['pattern' => ['nullable', Rule::in(['square', 'triangular'])], 'rotation' => ['nullable', 'numeric', 'between:0,360'], 'start' => ['nullable', Rule::in(['fixed', 'random'])]];
        $by = ['by' => ['nullable', Rule::in(['spacing', 'count'])], 'spacing' => $metres, 'count' => $count];

        $rules = match ($method) {
            SamplingMethod::Grid => [...$by, ...$grid, 'start_point' => ['nullable', 'array', 'list', 'size:2'], 'start_point.0' => ['numeric', 'between:-180,180'], 'start_point.1' => ['numeric', 'between:-90,90'], ...$seed],
            SamplingMethod::Random => ['count' => $count, 'min_distance' => ['nullable', 'numeric', 'between:0,500000'], 'max_attempts' => ['nullable', 'integer', 'between:1,'.Generator::MAX_ATTEMPTS], ...$seed],
            SamplingMethod::Stratified => [
                'count' => $count, 'share' => ['nullable', Rule::in(['equal', 'area', 'custom'])], 'minimum' => ['nullable', 'integer', 'between:0,'.Generator::MAX_POINTS],
                'placement' => ['nullable', Rule::in(['random', 'grid'])], ...$grid, 'min_distance' => ['nullable', 'numeric', 'between:0,500000'], 'max_attempts' => ['nullable', 'integer', 'between:1,'.Generator::MAX_ATTEMPTS], ...$seed,
            ],
            SamplingMethod::Line => [...$by, 'offset' => ['nullable', 'numeric', 'between:0,500000']],
            SamplingMethod::Manual => [],
        };

        return array_combine(array_map(fn (string $key) => "settings.{$key}", array_keys($rules)), array_values($rules));
    }

    /** Only what the method knows, numbers as numbers. @param  array<string, mixed>  $settings  @return array<string, mixed> */
    public static function clean(SamplingMethod $method, array $settings): array
    {
        $known = array_flip(array_map(fn (string $key) => substr($key, 9), array_keys(self::rules($method))));
        $settings = array_filter(array_intersect_key($settings, $known), fn ($value) => $value !== null && $value !== '');
        foreach ($settings as $key => $value) {
            $settings[$key] = match (true) {
                in_array($key, ['count', 'seed', 'max_attempts', 'minimum'], true) => (int) $value,
                in_array($key, ['spacing', 'rotation', 'min_distance', 'offset'], true) => (float) $value,
                $key === 'start_point' => array_map(floatval(...), $value),
                default => $value,
            };
        }

        return $settings;
    }

    /** @param  array<string, mixed>  $settings  @return array<string, mixed> */
    public static function complete(SamplingMethod $method, array $settings, ?int $target): array
    {
        $defaults = ['pattern' => 'square', 'by' => 'spacing', 'rotation' => 0.0, 'start' => 'random', 'share' => 'area', 'minimum' => 0, 'placement' => 'random', 'offset' => 0.0];
        $settings = [...array_intersect_key($defaults, array_flip(array_map(fn (string $key) => substr($key, 9), array_keys(self::rules($method))))), ...$settings];
        $needs = in_array($method, [SamplingMethod::Random, SamplingMethod::Stratified], true) || ($settings['by'] ?? null) === 'count' ? 'count' : ($method === SamplingMethod::Manual ? null : 'spacing');
        $needs === 'count' && $target !== null && $settings['count'] ??= $target;
        $needs === null || isset($settings[$needs]) || throw ValidationException::withMessages(["settings.{$needs}" => [$needs === 'count' ? 'Enter the number of points.' : 'Enter the spacing in metres.']]);
        ($settings['start'] ?? null) === 'fixed' && $method === SamplingMethod::Grid && ! isset($settings['start_point'])
            && throw ValidationException::withMessages(['settings.start_point' => ['Choose the start point of the grid, or let it be random.']]);
        if (array_key_exists('settings.seed', self::rules($method))) {
            $settings['seed'] ??= random_int(1, SeededRandom::MAX_SEED);
        }
        ksort($settings);

        return $settings;
    }
}
