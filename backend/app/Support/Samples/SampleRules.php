<?php

namespace App\Support\Samples;

use App\Enums\DepthReference;
use App\Enums\FieldReading;
use App\Enums\QcKind;
use App\Enums\SampleType;
use App\Support\Sites\Coordinate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** What may be written in each field of a sample: the same for the form and a CSV file. What belongs together is checked by SampleChecks. */
final class SampleRules
{
    /** field of the API => column, where the names differ */
    private const COLUMNS = ['notes' => 'sample_description', 'depth_top' => 'sample_depth', 'details' => 'type_details', 'team' => 'team_member_ids'];

    /** Not columns of the sample. */
    public const EXTRA = ['containers', 'readings', 'status', 'version', 'reason', 'request_key', 'confirm_details'];

    /** @return array<string, array<int, mixed>> */
    public static function all(?SampleType $type): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];
        $day = ['nullable', 'date_format:Y-m-d', 'after:1950-01-01', 'before:2100-01-01'];
        $time = ['nullable', 'date_format:H:i'];
        $fields = $type?->fields() ?? [];

        return [
            'sampling_site_id' => ['required', 'integer'], 'sampling_visit_id' => ['nullable', 'integer'],
            'sample_type' => ['required', Rule::enum(SampleType::class)], 'field_code' => $text(50),
            'collection_kind' => ['nullable', Rule::in(['grab', 'composite'])], 'composite_count' => ['nullable', 'integer', 'between:2,1000'],
            'composite_parts' => ['nullable', 'array', 'list', 'max:50'], 'composite_parts.*' => ['string', 'max:100'],
            'qc_kind' => ['nullable', Rule::enum(QcKind::class)], 'original_sample_id' => ['nullable', 'integer'],
            'collection_method' => $text(255), 'weather' => $text(255), 'notes' => $text(5000),
            'planned_date' => $day, 'planned_time' => $time,
            'collection_date' => $day, 'collection_time' => $time, 'time_unknown_reason' => $text(255),
            'collected_timezone' => ['nullable', 'string', 'timezone:all_with_bc'],
            'collected_by' => ['nullable', 'integer'], 'team' => ['nullable', 'array', 'list', 'max:30'], 'team.*' => ['integer', 'distinct'],
            'details' => ['nullable', $fields === [] ? 'array' : 'array:'.implode(',', array_keys($fields)), ...($type !== null && $fields === [] ? ['max:0'] : [])],
            ...collect($fields)->mapWithKeys(fn (array $field, string $key) => ["details.{$key}" => ['nullable', ...match ($field['kind']) {
                'choice' => ['in:'.implode(',', $field['options'])], 'number' => ['numeric', "between:0,{$field['max']}"], 'yes_no' => ['boolean'], default => ['string', 'max:255'],
            }]])->all(),
            'is_filtered' => ['nullable', 'boolean'], 'filtered_where' => ['nullable', Rule::in(SampleLists::FILTERED_WHERE)], 'filter_pore_um' => ['nullable', 'numeric', 'between:0.001,100'],
            'depth_top' => ['nullable', 'numeric', 'decimal:0,3', 'between:0,1000000'], 'depth_bottom' => ['nullable', 'numeric', 'decimal:0,3', 'between:0,1000000'],
            'depth_unit' => ['nullable', Rule::in(['cm', 'm'])], 'depth_reference' => ['nullable', Rule::enum(DepthReference::class)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'gps_accuracy' => ['nullable', 'numeric', 'between:0,100000'],
            // How a position was found, and why somebody went on although something looked wrong. See STEP 16.
            'gps_source' => ['sometimes', 'nullable', Rule::in(['gps', 'manual', 'map'])], 'gps_altitude' => ['sometimes', 'nullable', 'numeric', 'between:-500,9000'],
            'gps_captured_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:+5 minutes'], 'unplanned_reason' => ['sometimes', ...$text(500)],
            'field_reasons' => ['sometimes', 'nullable', 'array', 'max:40'], 'field_reasons.*' => ['string', 'max:500'],
            ...self::nested('containers.*.', self::container()), 'containers' => ['nullable', 'array', 'list', 'max:'.SampleLists::MAX_CONTAINERS],
            ...self::readings(),
        ];
    }

    /** @return array<string, array<int, mixed>> Of one container */
    public static function container(): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];

        return [
            'type' => ['required', Rule::in(SampleLists::CONTAINERS)], 'amount' => ['nullable', 'numeric', 'decimal:0,3', 'between:0,1000000'], 'unit' => ['nullable', Rule::in(SampleLists::UNITS)],
            'purpose' => $text(255), 'condition' => ['nullable', Rule::in(SampleLists::CONDITIONS)], 'storage_place' => $text(255),
            'preservation_method' => ['nullable', Rule::in(SampleLists::PRESERVATIONS)], 'preservation_chemical' => $text(100), 'preservation_amount' => $text(50),
            'preservation_ph' => ['nullable', 'numeric', 'between:0,14'], 'storage_temperature' => ['nullable', 'numeric', 'between:-200,60'],
            'preserved_at' => ['nullable', 'date', 'before_or_equal:+5 minutes'], 'preserved_by' => ['nullable', 'integer'], 'exception_reason' => $text(500),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function readings(): array
    {
        return [
            'readings' => ['nullable', 'array', 'list', 'max:'.count(FieldReading::cases())],
            'readings.*.parameter' => ['required', 'distinct', Rule::enum(FieldReading::class)], 'readings.*.value' => ['required', 'numeric'], 'readings.*.unit' => ['required', 'string', 'max:10'],
            'readings.*.instrument' => ['nullable', 'string', 'max:100'], 'readings.*.measured_at' => ['nullable', 'date', 'before_or_equal:+5 minutes'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'sampling_site_id.required' => 'Choose the sampling site.', 'sample_type.required' => 'Choose the sample type. For water, choose Groundwater or Surface Water.',
            'details.array' => 'Some of the fields do not belong to this sample type.', 'details.max' => 'Some of the fields do not belong to this sample type.',
            'collection_time.date_format' => 'Write the time like 14:05.', 'planned_time.date_format' => 'Write the time like 14:05.',
            'containers.*.type.required' => 'Choose the type of the container.', 'containers.max' => 'A sample can have :max containers at most.',
            'readings.*.value.required' => 'Enter the value.', 'readings.*.value.numeric' => 'This is not a number.', 'readings.*.unit.required' => 'Choose the unit.',
            'composite_count.between' => 'A composite sample has at least 2 sub-samples.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        $names = [
            'sampling_site_id' => 'site', 'sampling_visit_id' => 'visit', 'field_code' => 'field ID', 'qc_kind' => 'QC kind', 'collected_timezone' => 'time zone', 'filter_pore_um' => 'pore size',
            'depth_top' => 'top depth', 'depth_bottom' => 'bottom depth', 'gps_accuracy' => 'accuracy', 'collected_by' => 'collector',
        ];
        foreach (SampleType::OFFERED as $type) {
            foreach ($type->fields() as $key => $field) {
                $names["details.{$key}"] = mb_strtolower($field['label']);
            }
        }
        foreach (array_keys(self::container()) as $key) {
            $names["containers.*.{$key}"] = str_replace('_', ' ', $key);
            $names[$key] ??= str_replace('_', ' ', $key);
        }

        return $names;
    }

    /** Coordinates as they were typed become decimal degrees; what cannot be read stays and is refused. @param  array<string, mixed>  $values  @return array<string, mixed> */
    public static function prepare(array $values): array
    {
        foreach (['latitude', 'longitude'] as $axis) {
            if (is_scalar($values[$axis] ?? null) && $values[$axis] !== '') {
                $values[$axis] = Coordinate::parse($values[$axis], $axis) ?? $values[$axis];
            }
        }

        return $values;
    }

    /** Validated values under the names of the columns. @param  array<string, mixed>  $values  @return array<string, mixed> */
    public static function columns(array $values): array
    {
        $columns = [];
        foreach (array_diff_key($values, array_flip(self::EXTRA)) as $key => $value) {
            $columns[self::COLUMNS[$key] ?? $key] = $value;
        }
        if (array_key_exists('type_details', $columns)) {
            $columns['type_details'] = array_filter($columns['type_details'] ?? [], fn ($value) => $value !== null && $value !== '') ?: null;
        }
        foreach (['collection_time', 'planned_time'] as $time) {
            ($columns[$time] ?? null) === null || $columns[$time] .= ':00'; // the way the database gives it back
        }
        isset($columns['gps_captured_at']) && $columns['gps_captured_at'] = Carbon::parse($columns['gps_captured_at'])->utc();
        foreach (['composite_parts', 'team_member_ids', 'field_reasons'] as $list) {
            array_key_exists($list, $columns) && $columns[$list] = $columns[$list] ?: null;
        }
        foreach (['collection_kind' => 'grab', 'qc_kind' => QcKind::Normal->value] as $key => $default) {
            array_key_exists($key, $columns) && $columns[$key] ??= $default;
        }

        return $columns;
    }

    /** The field of the form for a column. */
    public static function field(string $column): string
    {
        return array_search($column, self::COLUMNS, true) ?: $column;
    }

    /** @param  array<string, array<int, mixed>>  $rules  @return array<string, array<int, mixed>> */
    private static function nested(string $prefix, array $rules): array
    {
        return collect($rules)->mapWithKeys(fn (array $rule, string $key) => [$prefix.$key => $rule])->all();
    }
}
