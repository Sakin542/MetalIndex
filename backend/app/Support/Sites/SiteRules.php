<?php

namespace App\Support\Sites;

use App\Enums\CoordinateSource;
use App\Enums\DepthReference;
use App\Enums\EnvironmentalMedium;
use App\Enums\SitePurpose;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Support\CommonRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The rules for a sampling site, the same for the form, a CSV file and the sites of a browser. */
final class SiteRules
{
    public const MAX_DEPTHS = 20;

    /**
     * @param  SiteType|null  $type  The type the site will have; null while it is unknown
     * @return array<string, array<int, mixed>>
     */
    public static function all(?SiteType $type): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];
        $fields = $type?->fields() ?? [];
        // In Bangladesh the longitude is about 90, so exchanged values are often refused before PlaceCheck sees them.
        $within = fn (int $limit, string $name) => ['numeric', fn (string $key, mixed $value, \Closure $fail) => is_numeric($value) && abs((float) $value) > $limit
            && $fail("A {$name} is between -{$limit} and {$limit}. Are latitude and longitude the wrong way round?")];

        return [
            'site_name' => ['required', 'string', 'max:255'],
            'field_code' => $text(50),
            'site_type' => ['required', Rule::enum(SiteType::class)],
            'type_description' => [Rule::requiredIf($type === SiteType::Other), 'nullable', 'string', 'max:255'],
            'sampling_environment' => ['nullable', Rule::enum(EnvironmentalMedium::class)->except([EnvironmentalMedium::Solid])],
            'purpose' => ['nullable', Rule::enum(SitePurpose::class)],
            'site_status' => ['nullable', Rule::enum(SiteStatus::class)->except([SiteStatus::Archived, SiteStatus::Proposed])],
            'description' => $text(5000), 'access_directions' => $text(5000), 'pollution_sources' => $text(5000), 'land_use' => $text(100),
            'details' => ['nullable', $fields === [] ? 'array' : 'array:'.implode(',', array_keys($fields)), ...($type !== null && $fields === [] ? ['max:0'] : [])],
            ...collect($fields)->mapWithKeys(fn (array $rules, string $key) => ["details.{$key}" => ['nullable', ...$rules]])->all(),
            'latitude' => ['required', ...$within(90, 'latitude')], 'longitude' => ['required', ...$within(180, 'longitude')],
            'elevation' => ['nullable', 'numeric', 'between:-500,9000'],
            'coordinate_source' => ['nullable', Rule::enum(CoordinateSource::class)],
            'coordinate_accuracy' => ['nullable', 'numeric', 'between:0,100000'],
            'coordinates_captured_at' => ['nullable', 'date', 'before_or_equal:+1 day'],
            'country' => ['nullable', ...CommonRules::countryCode()],
            'division' => $text(100), 'district' => $text(100), 'subdistrict' => $text(100), 'union_ward' => $text(100), 'village' => $text(100), 'postal_code' => $text(20), 'address' => $text(255),
            ...self::depths(),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function depths(): array
    {
        return [
            'depths' => ['nullable', 'array', 'list', 'max:'.self::MAX_DEPTHS],
            'depths.*.measured_from' => ['required', Rule::enum(DepthReference::class)],
            'depths.*.min_depth' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999'],
            'depths.*.max_depth' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999'],
            'depths.*.unit' => ['required', Rule::in(['cm', 'm'])],
        ];
    }

    /** Between the rows of the depths: checked after the rules above. @param  list<array<string, mixed>>  $depths  @return array<string, list<string>> */
    public static function depthErrors(array $depths): array
    {
        $errors = [];
        $byReference = [];
        foreach ($depths as $i => $depth) {
            [$min, $max] = [self::metres($depth['min_depth'], $depth['unit']), self::metres($depth['max_depth'], $depth['unit'])];
            (float) $max > 10000 && $errors["depths.{$i}.max_depth"] = ['A depth can be 10,000 m at most.'];
            (float) $min > (float) $max && $errors["depths.{$i}.min_depth"] = ['The upper end must not be deeper than the lower end.'];
            $byReference[$depth['measured_from']][] = [(float) $min, (float) $max, $i];
        }
        foreach ($errors === [] ? $byReference : [] as $intervals) {
            sort($intervals);
            foreach (array_slice($intervals, 1) as $n => [$min, $max, $i]) {
                [$lastMin, $lastMax, $last] = $intervals[$n];
                // 0-15 and 15-30 only touch each other.
                if ($min < $lastMax || ($min === $lastMin && $max === $lastMax)) {
                    $errors["depths.{$i}.min_depth"] = ['This interval overlaps with interval '.($last + 1).', measured from the same surface.'];
                }
            }
        }

        return $errors;
    }

    public static function metres(mixed $value, string $unit): string
    {
        return number_format((float) $value / ($unit === 'cm' ? 100 : 1), 4, '.', '');
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $write = 'Write it like :example, or as degrees, minutes and seconds.';

        return [
            'site_name.required' => 'Give the site a name.',
            'type_description.required' => 'Describe the type of this site.',
            'latitude.required' => 'Enter the latitude.', 'longitude.required' => 'Enter the longitude.',
            'latitude.numeric' => 'This is not a latitude. '.str_replace(':example', '23.7104123 or 23°42\'37.5"N', $write),
            'longitude.numeric' => 'This is not a longitude. '.str_replace(':example', '90.4074423 or 90°24\'26.8"E', $write),
            'country.regex' => 'Use the two letters of the country, e.g. BD.', 'country.size' => 'Use the two letters of the country, e.g. BD.',
            'depths.*.min_depth.between' => 'A depth cannot be negative or larger than 99,999.', 'depths.*.max_depth.between' => 'A depth cannot be negative or larger than 99,999.',
            'depths.*.*.required' => 'Fill in this field.', 'depths.max' => 'A site can have at most :max depth intervals.',
            'details.array' => 'Some of the fields do not belong to the type of the site.', 'details.max' => 'Some of the fields do not belong to the type of the site.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'site_name' => 'name', 'site_status' => 'status', 'subdistrict' => 'sub-district', 'union_ward' => 'union or ward', 'coordinate_accuracy' => 'accuracy', 'coordinates_captured_at' => 'capture time',
            'details.water_name' => 'name of the water', 'details.flow_direction' => 'flow direction', 'details.distance_from_source_km' => 'distance from the source',
            'details.total_depth_m' => 'total depth', 'details.well_use' => 'use of the well', 'details.owner_type' => 'owner type', 'details.installation_year' => 'installation year',
            'details.crop' => 'crop', 'details.soil_texture' => 'soil texture', 'depths.*.min_depth' => 'upper end', 'depths.*.max_depth' => 'lower end', 'depths.*.measured_from' => 'surface', 'depths.*.unit' => 'unit',
        ];
    }

    /** Coordinates as they were typed become decimal degrees; what cannot be read stays and is refused by the rules. @param  array<string, mixed>  $values  @return array<string, mixed> */
    public static function prepare(array $values): array
    {
        foreach (['latitude', 'longitude'] as $axis) {
            if (($values[$axis] ?? null) !== null && $values[$axis] !== '') {
                $values[$axis] = Coordinate::parse($values[$axis], $axis) ?? (is_numeric($values[$axis]) ? 'unreadable' : $values[$axis]);
            }
        }

        return $values;
    }

    /** Validated values as the table keeps them. @param  array<string, mixed>  $values  @return array<string, mixed> */
    public static function columns(array $values): array
    {
        unset($values['depths']);
        if (array_key_exists('details', $values)) {
            $details = array_filter($values['details'] ?? [], fn ($value) => $value !== null && $value !== '');
            $values['details'] = $details === [] ? null : $details;
        }
        if (($values['coordinates_captured_at'] ?? null) !== null) {
            $values['coordinates_captured_at'] = Carbon::parse($values['coordinates_captured_at'])->setTimezone(config('app.timezone'));
        }
        // An empty status keeps the one it has.
        if (array_key_exists('site_status', $values) && $values['site_status'] === null) {
            unset($values['site_status']);
        }

        return $values;
    }
}
