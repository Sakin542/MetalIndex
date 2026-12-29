<?php

namespace App\Support\Samples;

use App\Enums\DepthReference;
use App\Enums\FieldReading;
use App\Enums\QcKind;
use App\Enums\SampleType;
use App\Models\Sample;
use App\Models\SampleContainer;

/** The columns of a CSV file with samples, the same for the template, the import and the export. */
final class SampleColumns
{
    public const REQUIRED = ['site_code', 'sample_type'];

    /** field => other names people give the column */
    public const FIELDS = [
        'site_code' => ['site', 'site_id', 'station'], 'sample_type' => ['type', 'matrix'], 'field_code' => ['field_id', 'bottle', 'bottle_number'], 'status' => [],
        'collection_date' => ['date', 'sampling_date'], 'collection_time' => ['time', 'sampling_time'], 'timezone' => ['time_zone', 'collected_timezone'], 'time_unknown_reason' => [],
        'collector' => ['collected_by', 'sampler'], 'collection_kind' => ['grab_or_composite'], 'composite_count' => ['sub_samples'], 'qc_kind' => ['qc', 'qc_type'], 'duplicate_of' => ['original', 'original_sample'],
        'collection_method' => ['method'], 'weather' => [], 'notes' => ['remarks', 'comment'], 'planned_date' => [],
        'depth_top' => ['depth', 'top_depth', 'depth_from'], 'depth_bottom' => ['bottom_depth', 'depth_to'], 'depth_unit' => [], 'depth_reference' => [],
        'latitude' => ['lat'], 'longitude' => ['long', 'lng', 'lon'], 'gps_accuracy' => ['accuracy', 'accuracy_m'],
        'filtered' => ['is_filtered'], 'filtered_where' => [], 'filter_pore_um' => ['pore_size', 'filter_pore_size'],
        'container_type' => ['container'], 'container_amount' => ['volume', 'amount', 'quantity'], 'container_unit' => ['volume_unit', 'quantity_unit'], 'preservation_method' => ['preservation'], 'preservation_chemical' => ['preservative'],
        'preservation_ph' => [], 'storage_temperature' => [], 'storage_place' => [], 'exception_reason' => [],
        'ph' => [], 'temperature_c' => ['temperature', 'water_temperature'], 'conductivity_us_cm' => ['conductivity', 'ec'], 'dissolved_oxygen_mg_l' => ['dissolved_oxygen', 'do'], 'redox_mv' => ['redox', 'orp'], 'turbidity_ntu' => ['turbidity'],
    ];

    /** column => [reading, unit] */
    private const READINGS = [
        'ph' => [FieldReading::Ph, 'pH'], 'temperature_c' => [FieldReading::Temperature, '°C'], 'conductivity_us_cm' => [FieldReading::Conductivity, 'µS/cm'],
        'dissolved_oxygen_mg_l' => [FieldReading::DissolvedOxygen, 'mg/L'], 'redox_mv' => [FieldReading::Redox, 'mV'], 'turbidity_ntu' => [FieldReading::Turbidity, 'NTU'],
    ];

    private const CONTAINER = [
        'container_type' => 'type', 'container_amount' => 'amount', 'container_unit' => 'unit', 'preservation_method' => 'preservation_method', 'preservation_chemical' => 'preservation_chemical',
        'preservation_ph' => 'preservation_ph', 'storage_temperature' => 'storage_temperature', 'storage_place' => 'storage_place', 'exception_reason' => 'exception_reason',
    ];

    /** The fields of all types. A column is only used for the types that have it. @return list<string> */
    public static function details(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (SampleType $t) => array_keys($t->fields()), SampleType::OFFERED))));
    }

    /** @return list<string> */
    public static function fields(): array
    {
        return [...array_keys(self::FIELDS), ...self::details()];
    }

    /** Which column of a file is which field, guessed from its name. @param  list<string>  $header  @return array<string, string> field => column */
    public static function guess(array $header): array
    {
        $columns = [];
        foreach ($header as $column) {
            $columns[self::plain($column)] ??= $column;
        }
        $guess = [];
        foreach (self::fields() as $field) {
            foreach ([$field, ...(self::FIELDS[$field] ?? [])] as $name) {
                if (isset($columns[$name]) && ! in_array($columns[$name], $guess, true)) {
                    $guess[$field] = $columns[$name];
                    break;
                }
            }
        }

        return $guess;
    }

    /**
     * A row as the form would send it. Codes and names are still looked up by the import.
     *
     * @param  array<string, string|null>  $row  field => text
     * @return array<string, mixed>
     */
    public static function values(array $row): array
    {
        // The export puts an apostrophe in front of text that a spreadsheet would run.
        $row = array_map(fn (?string $text) => $text === null ? null : preg_replace("/^'(?=\\s*[=+\\-@\\t\\r])/", '', $text), $row);
        $type = isset($row['sample_type']) ? self::type($row['sample_type']) : null;
        $values = array_intersect_key($row, array_flip([
            'field_code', 'collection_date', 'time_unknown_reason', 'composite_count', 'collection_method', 'weather', 'notes', 'planned_date', 'depth_top', 'depth_bottom', 'latitude', 'longitude', 'gps_accuracy', 'filter_pore_um',
        ]));
        $values['sample_type'] = $type?->value ?? ($row['sample_type'] ?? null);
        isset($row['collection_time']) && $values['collection_time'] = preg_match('/^(\d):(\d\d)/', $row['collection_time'], $m) === 1 ? "0{$m[1]}:{$m[2]}" : (preg_match('/^(\d\d:\d\d):\d\d$/D', $row['collection_time'], $m) === 1 ? $m[1] : $row['collection_time']);
        isset($row['timezone']) && $values['collected_timezone'] = $row['timezone'];
        isset($row['depth_unit']) && $values['depth_unit'] = strtolower($row['depth_unit']);
        isset($row['filtered']) && $values['is_filtered'] = self::yes($row['filtered']);
        foreach (['status', 'collection_kind', 'filtered_where'] as $field) {
            isset($row[$field]) && $values[$field] = self::plain($row[$field]);
        }
        isset($row['qc_kind']) && $values['qc_kind'] = self::match($row['qc_kind'], QcKind::cases());
        isset($row['depth_reference']) && $values['depth_reference'] = self::match($row['depth_reference'], DepthReference::cases());

        foreach ($type?->fields() ?? [] as $key => $field) {
            isset($row[$key]) && $values['details'][$key] = match ($field['kind']) {
                'choice' => self::plain($row[$key]), 'yes_no' => self::yes($row[$key]), default => $row[$key],
            };
        }
        $container = [];
        foreach (self::CONTAINER as $column => $field) {
            isset($row[$column]) && $container[$field] = in_array($field, ['type', 'preservation_method'], true) ? self::plain($row[$column]) : $row[$column];
        }
        $container === [] || $values['containers'] = [$container];
        foreach (self::READINGS as $column => [$reading, $unit]) {
            isset($row[$column]) && $values['readings'][] = ['parameter' => $reading->value, 'value' => $row[$column], 'unit' => $unit];
        }

        return $values;
    }

    /** @return list<string> */
    public static function exported(): array
    {
        return ['sample_code', 'project_code', 'site_name', ...self::fields(), 'collected_at_utc', 'depth_top_m', 'depth_bottom_m', 'containers', 'site_distance_m', 'holding_ends_at_utc', 'holding_time_not_set', 'team', 'created_at_utc'];
    }

    /** One sample for the export, with the relations of SampleTransferController::export(). Notes only for people who work in the project. @param  array<int, string>  $people  @param  list<string>  $notSet  @return list<mixed> */
    public static function row(Sample $s, bool $internal, array $people, array $notSet): array
    {
        /** @var SampleContainer|null $first */
        $first = $s->containers->first();
        $number = fn (mixed $v) => $v === null ? null : (float) $v;
        $yes = fn (?bool $v) => $v === null ? null : ($v ? 'yes' : 'no');
        $values = [
            ...array_map(fn (mixed $v) => is_bool($v) ? $yes($v) : $v, $s->type_details ?? []),
            'sample_code' => $s->sample_code, 'project_code' => $s->project->project_code, 'site_name' => $s->samplingSite?->site_name, 'site_code' => $s->samplingSite?->site_code,
            'sample_type' => $s->sample_type->value, 'field_code' => $s->field_code, 'status' => $s->status->value,
            'collection_date' => $s->collection_date?->toDateString(), 'collection_time' => $s->collection_time === null ? null : substr($s->collection_time, 0, 5), 'timezone' => $s->collected_timezone, 'time_unknown_reason' => $s->time_unknown_reason,
            'collector' => $s->collector?->name, 'collection_kind' => $s->collection_kind, 'composite_count' => $s->composite_count, 'qc_kind' => $s->qc_kind->value, 'duplicate_of' => $s->original?->sample_code,
            'collection_method' => $s->collection_method, 'weather' => $s->weather, 'notes' => $internal ? $s->sample_description : null, 'planned_date' => $s->planned_date?->toDateString(),
            'depth_top' => $number($s->sample_depth), 'depth_bottom' => $number($s->depth_bottom), 'depth_unit' => $s->depth_unit, 'depth_reference' => $s->depth_reference?->value,
            'latitude' => $number($s->latitude), 'longitude' => $number($s->longitude), 'gps_accuracy' => $number($s->gps_accuracy),
            'filtered' => $yes($s->is_filtered), 'filtered_where' => $s->filtered_where, 'filter_pore_um' => $number($s->filter_pore_um),
            'collected_at_utc' => $s->collected_at?->format('Y-m-d H:i'), 'depth_top_m' => $number($s->depth_top_m), 'depth_bottom_m' => $number($s->depth_bottom_m), 'containers' => $s->containers->count(),
            'site_distance_m' => $s->site_distance_m, 'holding_ends_at_utc' => $s->holding_ends_at?->format('Y-m-d H:i'), 'holding_time_not_set' => implode(', ', $notSet), 'created_at_utc' => $s->created_at?->copy()->utc()->format('Y-m-d H:i'),
            'team' => implode(', ', array_filter(array_map(fn (int $id) => $people[$id] ?? null, $s->team_member_ids ?? []))),
        ];
        foreach (self::CONTAINER as $column => $field) {
            $value = $first?->getAttribute($field);
            $values[$column] = in_array($field, ['amount', 'preservation_ph', 'storage_temperature'], true) ? $number($value) : $value;
        }
        foreach (self::READINGS as $column => [$reading, $unit]) {
            $values[$column] = $number($s->readings->first(fn ($r) => $r->parameter === $reading && $r->unit === $unit)?->value);
        }

        return array_map(fn (string $column) => $values[$column] ?? null, self::exported());
    }

    private static function type(string $text): ?SampleType
    {
        $plain = self::plain($text);
        foreach (SampleType::OFFERED as $type) {
            if (in_array($plain, [$type->value, strtolower($type->code()), str_replace('_', '', $type->value)], true) || $plain === 'ground_water' && $type === SampleType::Groundwater) {
                return $type;
            }
        }

        return null;
    }

    private static function yes(string $text): bool|string
    {
        return match (mb_strtolower($text)) {
            'yes', 'y', 'true', '1' => true, 'no', 'n', 'false', '0' => false, default => $text,
        };
    }

    /** @param  list<\BackedEnum>  $cases */
    private static function match(string $text, array $cases): string
    {
        $plain = self::plain($text);
        foreach ($cases as $case) {
            if (in_array($plain, [$case->value, self::plain($case->label())], true)) {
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
