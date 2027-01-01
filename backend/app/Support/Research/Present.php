<?php

namespace App\Support\Research;

use App\Models\IndexResult;
use App\Models\Measurement;
use App\Services\Units\UnitPreferences;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A research record as the API sends it: plain dates and numbers, no paths of files. */
final class Present
{
    private const HIDDEN = ['organization_id', 'file_path', 'checksum', 'location', 'deleted_at', 'input_snapshot', 'calculation_metadata'];

    /** @return array<string, mixed> */
    public static function row(Model $record, ?Workflow $workflow = null): array
    {
        $row = [];

        foreach (array_diff_key($record->attributesToArray(), array_flip(self::HIDDEN)) as $key => $value) {
            $cast = $record->getCasts()[$key] ?? null;
            $row[$key] = match (true) {
                $value === null => null,
                // Not from $value: that is UTC, where midnight in Dhaka is still the day before.
                $cast === 'date' || $key === 'transfer_date' => $record->getAttribute($key)->toDateString(),
                is_string($cast) && str_starts_with($cast, 'decimal') => (float) $value,
                default => $value,
            };
        }
        foreach ($record->getRelations() as $name => $related) {
            if ($related instanceof Model) {
                $row[Str::snake($name)] = self::row($related);
            } elseif ($related instanceof Collection) {
                $row[Str::snake($name)] = $related->map(fn (Model $one) => self::row($one))->values()->all();
            } else {
                $row[Str::snake($name)] = null;
            }
        }

        // An index of one metal (CF, Igeo, EF) says nothing without its name and reference.
        if ($record instanceof IndexResult) {
            $row += ['metal' => $record->calculation_metadata['metal'] ?? null, 'reference' => $record->calculation_metadata['standard'] ?? null];
        }

        // The reported value stays as it is; beside it, the same one in the unit the organization chose.
        if ($workflow !== null && $record instanceof Measurement && $record->relationLoaded('sample')) {
            $row['shown_as'] = app(UnitPreferences::class)->show($record);
        }

        return $workflow === null ? $row : [...$row, 'can' => $workflow->can($record)];
    }

    /** For CSV: names instead of IDs, nothing nested. @return array<string, mixed> */
    public static function flat(Model $record): array
    {
        $flat = [];

        foreach (self::row($record) as $key => $value) {
            if (is_array($value)) {
                $name = $value['name'] ?? $value['site_name'] ?? $value['sample_code'] ?? null;
                if (! array_is_list($value) && $name !== null) {
                    $flat[$key] = $name;
                }
            } elseif (! str_ends_with($key, '_id') && ! str_ends_with($key, '_by') && $key !== 'assigned_to') {
                $flat[$key] = is_bool($value) ? ($value ? 'yes' : 'no') : $value;
            }
        }

        return $flat;
    }
}
