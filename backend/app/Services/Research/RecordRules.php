<?php

namespace App\Services\Research;

use App\Enums\ConcentrationUnit;
use App\Enums\SampleStatus;
use App\Models;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Rules between the fields of a record, for new and changed ones, from a form or a file. */
final class RecordRules
{
    /** @throws ValidationException */
    public static function check(Model $record): void
    {
        $errors = match (true) {
            $record instanceof Models\Measurement => self::measurement($record),
            $record instanceof Models\ProjectTask => self::task($record),
            default => [],
        };

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private static function measurement(Models\Measurement $result): array
    {
        $medium = $result->loadMissing('sample')->sample->sample_type->medium();

        return array_filter([
            'sample_id' => ! $result->exists && in_array($result->sample->status, [SampleStatus::Planned, SampleStatus::Cancelled], true) ? 'This sample is '.mb_strtolower($result->sample->status->label()).', so it has no results.' : null,
            'unit' => $medium->allowsUnit(ConcentrationUnit::from($result->unit)) ? null
                : 'This unit does not fit the sample. Use '.implode(' or ', array_column($medium->units(), 'value')).'.',
            'measured_value' => match (true) {
                $result->value_qualifier === null && $result->measured_value === null => 'Enter a value, or mark the result as below the detection limit.',
                $result->value_qualifier !== null && $result->measured_value !== null => 'A result below the detection limit has no value.',
                default => null,
            },
            'detection_limit' => $result->value_qualifier !== null && $result->detection_limit === null ? 'Enter the detection limit.' : null,
        ]);
    }

    /** A task must not show the name of a project to somebody who is not in it. */
    private static function task(Models\ProjectTask $task): array
    {
        if ($task->assigned_to === null || ! $task->isDirty('assigned_to')) {
            return [];
        }
        $person = Models\User::query()->find($task->assigned_to);

        return $person !== null && ProjectAccess::for($person)->sees($task->project()->firstOrFail()) ? [] : ['assigned_to' => 'This person is not in the project.'];
    }
}
