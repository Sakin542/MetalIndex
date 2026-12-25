<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums\MeasurementStatus;
use App\Http\Responses\ApiResponse;
use App\Models;
use App\Models\Project;
use App\Services\Research\RecordRules;
use App\Support\Research\ResearchModules;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Samples and results from CSV. Either the whole file is saved or nothing, and every
 * problem names its row, so a corrected file can simply be sent again.
 */
class ImportController extends ResearchController
{
    private const MAX_ROWS = 1000;

    private const MAX_MESSAGES = 50;

    /** POST /samples/import */
    public function samples(Request $request): JsonResponse
    {
        $this->requirePermission('field_data.import');
        $project = $this->workingProject($request);
        $sites = $project->samplingSites()->pluck('id', 'site_code');

        return $this->import($request, 'samples', ['site_code', 'sample_code', 'sample_type', 'collection_date'], function (array $row) use ($project, $sites) {
            return [
                [...$row, 'project_id' => $project->id, 'sampling_site_id' => $sites[$row['site_code']] ?? null, 'collected_by' => $this->user()->id],
                isset($sites[$row['site_code']]) ? null : "There is no site \"{$row['site_code']}\" in this project.",
            ];
        });
    }

    /** POST /measurements/import */
    public function measurements(Request $request): JsonResponse
    {
        $this->requirePermission('measurements.import');
        $project = $this->workingProject($request);
        $samples = $project->samples()->pluck('id', 'sample_code');
        $metals = Models\HeavyMetal::query()->active()->pluck('id', 'symbol');
        $laboratories = Models\Laboratory::query()->pluck('id', 'laboratory_code');
        $methods = Models\AnalyticalMethod::query()->pluck('id', 'method_code');

        return $this->import($request, 'measurements', ['sample_code', 'metal', 'value', 'unit', 'date', 'laboratory_code', 'method_code'], function (array $row) use ($samples, $metals, $laboratories, $methods) {
            // "<" or "<0.01": below the detection limit.
            $below = str_starts_with($row['value'] ?? '', '<');
            $limit = $below && strlen($row['value']) > 1 ? trim(substr($row['value'], 1)) : ($row['detection_limit'] ?? null);
            $unknown = match (true) {
                ! isset($samples[$row['sample_code']]) => "There is no sample \"{$row['sample_code']}\" in this project.",
                ! isset($metals[$row['metal']]) => "\"{$row['metal']}\" is not a metal symbol.",
                ! isset($laboratories[$row['laboratory_code']]) => "There is no laboratory \"{$row['laboratory_code']}\".",
                ! isset($methods[$row['method_code']]) => "There is no method \"{$row['method_code']}\".",
                default => null,
            };

            return [[
                'sample_id' => $samples[$row['sample_code']] ?? null, 'heavy_metal_id' => $metals[$row['metal']] ?? null,
                'laboratory_id' => $laboratories[$row['laboratory_code']] ?? null, 'analytical_method_id' => $methods[$row['method_code']] ?? null,
                'measured_value' => $below ? null : $row['value'], 'value_qualifier' => $below ? '<LOD' : null, 'detection_limit' => $limit,
                'unit' => str_replace('µ', 'u', $row['unit'] ?? ''), 'measurement_date' => $row['date'], 'remarks' => $row['remarks'] ?? null, 'analyst_id' => $this->user()->id,
            ], $unknown];
        });
    }

    /**
     * @param  list<string>  $columns  Needed in the first row
     * @param  Closure(array<string, string|null>): array{array<string, mixed>, string|null}  $map  Values of the record, and what could not be found
     */
    private function import(Request $request, string $module, array $columns, Closure $map): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:'.config('metalindex.uploads.max_kb')]]);
        $rows = $this->read($request->file('file')->getRealPath(), $columns);
        $definition = ResearchModules::get($module);
        $errors = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $number => $row) {
                [$values, $unknown] = $map($row);
                $messages = $unknown === null ? $this->save($definition->model, $values, ($definition->rules)(null)) : [$unknown];
                foreach ($messages as $message) {
                    $errors[] = "Row {$number}: {$message}";
                }
                if (count($errors) >= self::MAX_MESSAGES) {
                    break;
                }
            }
            $errors === [] ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }
        $this->activity->log('research', "{$module}_imported", 'Imported '.count($rows)." {$module}", new: ['rows' => count($rows), 'project_id' => (int) $request->input('project_id')]);

        return ApiResponse::created(['imported' => count($rows)], count($rows).' rows imported.');
    }

    /** @param  class-string<Model>  $class  @return list<string> Problems of the row; none = saved. */
    private function save(string $class, array $values, array $rules): array
    {
        $validator = Validator::make($values, $rules);
        if ($validator->fails()) {
            return $validator->errors()->all();
        }
        $record = (new $class)->fill(array_intersect_key($values, $rules));
        $record->forceFill(array_intersect_key($values, ['collected_by' => 0, 'analyst_id' => 0]));
        if ($record instanceof Models\Measurement) {
            $record->measurement_status = MeasurementStatus::Pending;
        }
        Gate::authorize('create', $record);
        try {
            RecordRules::check($record);
            $record->save();
        } catch (ValidationException $e) {
            return $e->validator->errors()->all();
        }

        return [];
    }

    /** @return array<int, array<string, string|null>> row number in the file => values */
    private function read(string $path, array $needed): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['file' => [$message]]);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        mb_check_encoding($text, 'UTF-8') || $fail('Save the file as CSV UTF-8 and try again.');
        $first = strtok($text, "\r\n") ?: '';
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $text);
        rewind($stream);

        $head = array_map(fn (?string $h) => strtolower(trim((string) $h)), fgetcsv($stream, separator: $separator, escape: '') ?: []);
        $missing = array_diff($needed, $head);
        $missing === [] || $fail('These columns are missing: '.implode(', ', $missing).'.');

        $rows = [];
        for ($number = 2; ($cells = fgetcsv($stream, separator: $separator, escape: '')) !== false; $number++) {
            $cells = array_map(fn (?string $c) => trim((string) $c) === '' ? null : trim((string) $c), $cells);
            if (array_filter($cells, fn ($c) => $c !== null) !== []) {
                $rows[$number] = array_combine($head, array_pad(array_slice($cells, 0, count($head)), count($head), null));
            }
            count($rows) <= self::MAX_ROWS || $fail('A file can have at most '.self::MAX_ROWS.' rows. Split it.');
        }
        fclose($stream);
        $rows !== [] || $fail('The file has no rows.');

        return $rows;
    }
}
