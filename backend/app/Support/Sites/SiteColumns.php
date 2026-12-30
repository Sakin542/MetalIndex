<?php

namespace App\Support\Sites;

use App\Enums\EnvironmentalMedium;
use App\Enums\SitePurpose;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\SamplingSite;
use App\Services\Sites\SiteService;

/** The columns of a CSV file with sites, the same for the template, the import and the export. */
final class SiteColumns
{
    public const REQUIRED = ['site_name', 'site_type', 'latitude', 'longitude'];

    /** field => other names people give the column */
    public const FIELDS = [
        'site_name' => ['name', 'site', 'station', 'station_name', 'location_name'], 'site_type' => ['type'],
        'latitude' => ['lat', 'y', 'gps_latitude'], 'longitude' => ['long', 'lng', 'lon', 'x', 'gps_longitude'],
        'field_code' => ['code', 'label', 'field_id'], 'purpose' => [], 'site_status' => ['status'], 'type_description' => ['other_type'], 'sampling_environment' => ['environment', 'medium'],
        'elevation' => ['altitude', 'elevation_m'], 'coordinate_accuracy' => ['accuracy', 'accuracy_m', 'gps_accuracy'], 'coordinates_captured_at' => ['captured_at', 'gps_time'],
        'country' => [], 'division' => ['state', 'province'], 'district' => [], 'subdistrict' => ['sub_district', 'upazila'], 'union_ward' => ['union', 'ward'], 'village' => ['locality', 'village_locality'], 'postal_code' => ['postcode', 'zip'], 'address' => [],
        'description' => [], 'access_directions' => ['directions', 'access'], 'pollution_sources' => ['nearby_pollution_sources'], 'land_use' => [],
        'water_name' => ['river', 'river_name'], 'flow_direction' => ['flow'], 'distance_from_source_km' => ['distance_from_source'],
        'total_depth_m' => ['well_depth', 'total_depth'], 'well_use' => ['use'], 'owner_type' => ['owner'], 'installation_year' => ['year_installed'], 'crop' => [], 'soil_texture' => ['texture'],
        'planned_depths' => ['depths'],
    ];

    /** Kept in the column `details` */
    private const DETAILS = ['water_name', 'flow_direction', 'distance_from_source_km', 'total_depth_m', 'well_use', 'owner_type', 'installation_year', 'crop', 'soil_texture'];

    /** Which column of a file is which field, guessed from its name. @param  list<string>  $header  @return array<string, string> field => column */
    public static function guess(array $header): array
    {
        $columns = [];
        foreach ($header as $column) {
            $columns[self::plain($column)] ??= $column;
        }
        $guess = [];
        foreach (self::FIELDS as $field => $names) {
            foreach ([$field, ...$names] as $name) {
                if (isset($columns[$name]) && ! in_array($columns[$name], $guess, true)) {
                    $guess[$field] = $columns[$name];
                    break;
                }
            }
        }

        return $guess;
    }

    /**
     * A row of a file as the form would send it.
     *
     * @param  array<string, string|null>  $row  field => text
     * @return array{array<string, mixed>, list<string>} Values, and what could not be read
     */
    public static function values(array $row): array
    {
        $errors = [];
        // The export puts an apostrophe in front of text that a spreadsheet would run.
        $row = array_map(fn (?string $text) => $text === null ? null : preg_replace("/^'(?=\\s*[=+\\-@\\t\\r])/", '', $text), $row);
        $enums = ['site_type' => SiteType::cases(), 'purpose' => SitePurpose::cases(), 'site_status' => array_filter(SiteStatus::cases(), fn (SiteStatus $s) => $s !== SiteStatus::Proposed), 'sampling_environment' => EnvironmentalMedium::cases()];
        foreach ($enums as $field => $cases) {
            if (($row[$field] ?? null) !== null) {
                $row[$field] = self::match($row[$field], $cases);
            }
        }
        foreach (['flow_direction', 'well_use', 'owner_type', 'soil_texture'] as $field) {
            isset($row[$field]) && $row[$field] = self::plain($row[$field]);
        }
        if (isset($row['country'])) {
            $row['country'] = strtolower($row['country']) === 'bangladesh' ? 'BD' : strtoupper($row['country']);
        }
        $depths = [];
        foreach (array_filter(array_map(trim(...), explode(';', $row['planned_depths'] ?? ''))) as $text) {
            if (preg_match('/^(\d+(?:\.\d+)?)\s*(?:-|–|to)\s*(\d+(?:\.\d+)?)\s*(cm|m)\s+(ground|water|bed)(?:\s+surface)?$/iu', $text, $m) !== 1) {
                $errors[] = "\"{$text}\" is not a depth. Write it like 0-15 cm ground; 15-30 cm ground.";

                continue;
            }
            $depths[] = ['min_depth' => $m[1], 'max_depth' => $m[2], 'unit' => strtolower($m[3]), 'measured_from' => strtolower($m[4])];
        }
        $details = array_filter(array_intersect_key($row, array_flip(self::DETAILS)), fn ($value) => $value !== null);
        $values = array_diff_key($row, array_flip([...self::DETAILS, 'planned_depths']));

        return [[...$values, 'details' => $details, 'depths' => $depths], $errors];
    }

    /** @return list<string> */
    public static function exported(): array
    {
        return ['site_code', 'project_code', ...array_keys(self::FIELDS), 'coordinate_source', 'registered_by', 'registered_at'];
    }

    /** One site for the export; how to get there only for people who work in the project. @return array<string, mixed> */
    public static function row(SamplingSite $site, bool $internal): array
    {
        $values = [];
        foreach (self::exported() as $field) {
            $values[$field] = match (true) {
                $field === 'project_code' => $site->project->project_code,
                $field === 'registered_by' => $site->creator?->name,
                $field === 'registered_at' => $site->created_at?->toDateString(),
                $field === 'planned_depths' => SiteService::depthText($site->depths),
                $field === 'access_directions' && ! $internal => null,
                $field === 'coordinates_captured_at' => $site->coordinates_captured_at?->toIso8601String(),
                in_array($field, self::DETAILS, true) => $site->details[$field] ?? null,
                default => ($value = $site->getAttribute($field)) instanceof \BackedEnum ? $value->value : $value,
            };
        }

        return $values;
    }

    /** The value or the label, however it is written; otherwise as it is, for the rules to refuse. @param  list<\BackedEnum>  $cases */
    private static function match(string $text, array $cases): string
    {
        $plain = self::plain($text);
        foreach ($cases as $case) {
            $label = self::plain($case->label());
            if (in_array($plain, [$case->value, $label], true) || ($case instanceof SiteType && in_array($plain, [explode('_', $case->value)[0].'_soil', "{$case->value}_water"], true))) {
                return $case->value;
            }
        }

        return $text;
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($text)), '_');
    }
}
