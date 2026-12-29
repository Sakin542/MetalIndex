<?php

namespace App\Services\Samples;

use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Jobs\ImportSamples;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleImport;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\CsvFile;
use App\Support\Samples\SampleColumns;
use App\Support\Samples\SampleRules;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Samples from a CSV file. The preview checks every row like the import does and saves
 * nothing. Only valid rows are imported, and a row that was imported before is recognised.
 */
class SampleFiles
{
    public const MAX = 5000;

    /** Up to here the person waits for it; longer files run in the queue. */
    public const AT_ONCE = 200;

    /** Rows saved together. In between the import looks whether it was cancelled. */
    private const STEP = 50;

    private const SHOWN = 200;

    /** Seconds of one job. The queue gives a job that takes 90 to a second worker, and others wait for their turn. */
    private const SECONDS = 45;

    /** @var array<string, int> */
    private array $sites = [];

    /** @var array<string, list<int>> name or email => IDs */
    private array $people = [];

    public function __construct(private readonly SampleService $samples, private readonly SampleChecks $checks, private readonly HoldingTimes $holding, private readonly ProjectHistory $history, private readonly SampleLive $live) {}

    /**
     * @param  array<int, array<string, string|null>>  $rows  row number => column => text
     * @param  array<string, string>  $columns  field => column
     * @return array<string, mixed>
     */
    public function preview(Project $project, array $rows, array $columns): array
    {
        return $this->checks->many(fn () => $this->look($project, $rows, $columns));
    }

    /** @param  array<int, array<string, string|null>>  $rows  @param  array<string, string>  $columns  @return array<string, mixed> */
    private function look(Project $project, array $rows, array $columns): array
    {
        $this->learn($project);
        $known = Sample::query()->withTrashed()->where('project_id', $project->id)->whereNotNull('import_key')->pluck('id', 'import_key');
        [$seen, $lines, $counts] = [[], [], ['ready' => 0, 'exists' => 0, 'invalid' => 0]];
        foreach ($rows as $number => $row) {
            [$values, $errors, $key] = $this->read($project, $row, $columns);
            if ($errors === [] && isset($seen[$key])) {
                $errors = [['column' => null, 'message' => "This is the same as row {$seen[$key]}."]];
            }
            $result = match (true) {
                $errors !== [] => 'invalid', isset($known[$key]) => 'exists', default => 'ready',
            };
            $warnings = [];
            if ($result === 'ready') {
                try {
                    $draft = $this->samples->draft($project, null, ['status' => 'collected', ...$values]);
                    $containers = array_map(fn (array $c) => new SampleContainer($c), $values['containers'] ?? []);
                    $problems = $this->problems($draft, $project, $values, $containers);
                    $problems === [] ? $warnings = array_column($this->checks->warnings($draft, $project, $values['readings'] ?? [], $containers), 'message') : [$errors, $result] = [$this->named($problems, $columns), 'invalid'];
                } catch (ApiException $e) {
                    [$errors, $result] = [[['column' => null, 'message' => $e->getMessage()]], 'invalid'];
                }
            }
            $result === 'invalid' || $seen[$key] ??= $number;
            $counts[$result]++;
            $lines[] = ['row' => $number, 'result' => $result, 'errors' => $errors, 'warnings' => $warnings, 'site_code' => $row[$columns['site_code']] ?? null, 'sample_type' => $values['sample_type'] ?? null,
                'collection_date' => $values['collection_date'] ?? null, 'field_code' => $values['field_code'] ?? null];
        }
        // What has to be corrected comes first, when there are too many rows to show.
        usort($lines, fn (array $a, array $b) => [$a['result'] !== 'invalid', $a['row']] <=> [$b['result'] !== 'invalid', $b['row']]);

        return ['rows' => array_slice($lines, 0, self::SHOWN), 'counts' => $counts, 'total' => count($lines)];
    }

    /** After the person confirmed it. @param  array<string, string>  $columns */
    public function start(User $actor, Project $project, UploadedFile $file, int $total, array $columns): SampleImport
    {
        $path = TenantFiles::put((string) file_get_contents($file->getRealPath()), 'sample-imports', 'csv');
        $import = ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $file, $total, $columns, $path) {
            SampleImport::query()->where('project_id', $project->id)->whereIn('status', SampleImport::OPEN)->exists() && throw ApiException::conflict('Another import of this project is still running.');

            return SampleImport::query()->create(['project_id' => $project->id, 'user_id' => $actor->getKey(), 'file_path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'settings' => ['columns' => $columns], 'total' => $total]);
        }, (new SampleImport)->fill(['project_id' => $project->id]));
        $total <= self::AT_ONCE ? $this->run($import) : ImportSamples::dispatch($import->id);

        return $import->refresh();
    }

    /** The rows of an import. After a while the rest is left to the next job. */
    public function run(SampleImport $import, int $seconds = self::SECONDS): void
    {
        $until = microtime(true) + $seconds;
        if (SampleImport::query()->whereKey($import->id)->where('status', 'queued')->update(['status' => 'running']) === 0) {
            return; // cancelled, or taken by another worker
        }
        $import->refresh();
        $actor = User::query()->findOrFail($import->user_id);
        $project = Project::query()->findOrFail($import->project_id);
        $columns = $import->settings['columns'];
        $goesOn = false;
        try {
            [, $rows] = CsvFile::read(TenantFiles::path($import->file_path), self::MAX);
            $this->learn($project);
            $this->live->quietly(function () use ($import, $actor, $project, $columns, $rows, $until) {
                foreach (array_chunk(array_slice($rows, $import->processed, null, true), self::STEP, true) as $some) {
                    $this->step($import, $actor, $project, $some, $columns);
                    if (microtime(true) >= $until || $import->status !== 'running') {
                        break;
                    }
                }
            });
            $goesOn = $import->processed < count($rows) && SampleImport::query()->whereKey($import->id)->where('status', 'running')->update(['status' => 'queued']) === 1;
            $goesOn ? ImportSamples::dispatch($import->id) : SampleImport::query()->whereKey($import->id)->where('status', 'running')->update(['status' => 'completed']);
        } finally {
            $goesOn || $this->close($import, 'failed');
        }
    }

    /** Rows that are saved stay; the rest is not imported. */
    public function cancel(User $actor, SampleImport $import): SampleImport
    {
        $import->user_id === $actor->getKey() || throw ApiException::forbidden('Only the person who started the import can cancel it.');
        $queued = SampleImport::query()->whereKey($import->id)->where('status', 'queued')->update(['status' => 'cancelled']) === 1;
        $queued || SampleImport::query()->whereKey($import->id)->where('status', 'running')->update(['status' => 'cancelled']) === 1 || throw ApiException::conflict('This import has ended already.');
        $queued && $this->close($import, 'cancelled');

        return $import->refresh();
    }

    /** The end, however it came: the file is removed, the history gets a line and open pages one message. An import that stopped in the middle gets this status. */
    public function close(SampleImport $import, string $status): void
    {
        SampleImport::query()->whereKey($import->id)->whereIn('status', SampleImport::OPEN)->update(['status' => $status]);
        $path = $import->refresh()->file_path;
        if ($path === null) {
            return; // done before
        }
        $import->update(['file_path' => null]);
        TenantFiles::delete($path);
        if ($import->imported > 0) {
            $this->history->add(Project::query()->findOrFail($import->project_id), 'samples_imported', "Imported {$import->imported} samples from a CSV file", null, array_filter([
                'file' => $import->original_name, 'imported' => $import->imported, 'already_there' => $import->existing, 'not_valid' => $import->refused, 'ended' => $import->status === 'completed' ? null : $import->status,
            ]), actor: User::query()->find($import->user_id));
            $this->live->many($import->project_id);
        }
    }

    /** @param  array<int, array<string, string|null>>  $rows  @param  array<string, string>  $columns */
    private function step(SampleImport $import, User $actor, Project $project, array $rows, array $columns): void
    {
        $counts = ['imported' => 0, 'existing' => 0, 'refused' => 0];
        $problems = $import->problems ?? [];
        ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $rows, $columns, &$counts, &$problems) {
            foreach ($rows as $number => $row) {
                [$values, $errors, $key] = $this->read($project, $row, $columns);
                if ($errors === [] && Sample::query()->withTrashed()->where('project_id', $project->id)->where('import_key', $key)->exists()) {
                    $counts['existing']++;

                    continue;
                }
                if ($errors === []) {
                    try {
                        // A row of its own: when it is refused, nothing of it stays.
                        DB::transaction(fn () => $this->samples->add($actor, $project, $values, ['import_key' => $key], 'Imported from a CSV file:'));
                        $counts['imported']++;

                        continue;
                    } catch (ValidationException $e) {
                        $errors = $this->named($e->errors(), $columns);
                    } catch (ApiException $e) {
                        $errors = [['column' => null, 'message' => $e->getMessage()]];
                    }
                }
                $counts['refused']++;
                count($problems) < self::SHOWN && array_push($problems, ...array_map(fn (array $error) => ['row' => $number, ...$error], $errors));
            }
        }, $this->samples->in($project));

        SampleImport::query()->whereKey($import->id)->incrementEach([...$counts, 'processed' => count($rows)], ['problems' => json_encode($problems) ?: null]);
        $import->refresh();
    }

    /** @param  array<string, string|null>  $row  @param  array<string, string>  $columns  @return array{array<string, mixed>, list<array{column: ?string, message: string}>, string} Values, problems, and what the row is recognised by */
    private function read(Project $project, array $row, array $columns): array
    {
        $texts = array_map(fn (string $column) => $row[$column] ?? null, $columns);
        $known = array_filter($texts, fn ($v) => $v !== null);
        ksort($known); // MySQL gives the matched columns back in another order than the file
        $key = hash('sha256', (string) json_encode($known));
        $values = SampleRules::prepare(SampleColumns::values($texts));
        $problem = fn (string $field, string $message) => [['column' => $columns[$field] ?? null, 'message' => $message]];
        $errors = [];

        $code = $texts['site_code'] ?? '';
        $values['sampling_site_id'] = $this->sites[mb_strtolower($code)] ?? null;
        $values['sampling_site_id'] === null && $errors = [...$errors, ...$problem('site_code', $code === '' ? 'Enter the ID of the site.' : "There is no site \"{$code}\" in this project.")];
        if (($texts['collector'] ?? null) !== null) {
            $found = $this->people[mb_strtolower($texts['collector'])] ?? [];
            count($found) === 1 ? $values['collected_by'] = $found[0] : $errors = [...$errors, ...$problem('collector', $found === [] ? "\"{$texts['collector']}\" is not a member of this project." : "Several members are called \"{$texts['collector']}\". Use the email address.")];
        }
        if (($texts['duplicate_of'] ?? null) !== null) {
            $values['original_sample_id'] = Sample::query()->where('project_id', $project->id)->where('sample_code', $texts['duplicate_of'])->value('id');
            $values['original_sample_id'] === null && $errors = [...$errors, ...$problem('duplicate_of', "There is no sample \"{$texts['duplicate_of']}\" in this project.")];
        }
        $type = SampleType::tryFrom((string) ($values['sample_type'] ?? ''));
        $type === null && $errors = [...$errors, ...$problem('sample_type', 'The sample type is groundwater, surface_water, soil or sediment. "Water" alone is not enough.')];
        in_array($values['status'] ?? 'collected', ['planned', 'collected'], true) || $errors = [...$errors, ...$problem('status', 'The status of an imported sample is planned or collected.')];
        if ($errors !== []) {
            return [$values, $errors, $key];
        }
        $check = Validator::make($values, SampleRules::all($type), SampleRules::messages(), SampleRules::attributes());

        return $check->fails() ? [$values, $this->named($check->errors()->messages(), $columns), $key] : [[...$check->validated(), ...array_intersect_key($values, ['status' => 0])], [], $key];
    }

    /** What the save would refuse. @param  list<SampleContainer>  $containers  @return array<string, list<string>> */
    private function problems(Sample $draft, Project $project, array $values, array $containers): array
    {
        $errors = [...$this->checks->errors($draft, $project), ...$this->checks->readingErrors($draft->sample_type, $values['readings'] ?? [])];
        $draft->isPlanned() || $errors += $this->checks->missing($draft, $containers !== []);
        foreach ($containers as $container) {
            $container->amount !== null && $container->unit === null && $errors['containers.0.unit'] = ['Choose the unit.'];
            ($container->exception_reason ?? '') === '' && ($problem = $this->holding->mismatch($draft, $container)) !== null && $errors['containers.0.exception_reason'] = ["{$problem} Say why it is different."];
        }

        return $errors;
    }

    /** Messages with the name of the column in the file. @param  array<string, list<string>>  $messages  @param  array<string, string>  $columns  @return list<array{column: ?string, message: string}> */
    private function named(array $messages, array $columns): array
    {
        $fields = ['sampling_site_id' => 'site_code', 'collected_by' => 'collector', 'original_sample_id' => 'duplicate_of', 'collected_timezone' => 'timezone', 'is_filtered' => 'filtered', 'containers' => 'container_type'];
        $named = [];
        foreach ($messages as $field => $some) {
            $field = preg_replace('/^(details|containers\.\d+)\./', '', $field);
            $field = $fields[$field] ?? ['type' => 'container_type', 'amount' => 'container_amount', 'unit' => 'container_unit'][$field] ?? $field;
            foreach ($some as $message) {
                $named[] = ['column' => $columns[$field] ?? ($field === 'exception_reason' ? $columns['container_type'] ?? null : null), 'message' => $message];
            }
        }

        return $named;
    }

    private function learn(Project $project): void
    {
        $this->sites = $project->samplingSites()->pluck('id', 'site_code')->mapWithKeys(fn (int $id, string $code) => [mb_strtolower($code) => $id])->all();
        $this->people = [];
        foreach ($project->members()->get(['users.id', 'users.name', 'users.email']) as $person) {
            $this->people[mb_strtolower($person->name)][] = $person->id;
            $this->people[mb_strtolower($person->email)][] = $person->id;
        }
    }

    /** @param  array<string, string>  $columns  field => column  @param  list<string>  $header */
    public static function requireColumns(array $columns, array $header): void
    {
        $unknown = [...array_diff(array_keys($columns), SampleColumns::fields()), ...array_diff($columns, $header)];
        $unknown === [] || throw ValidationException::withMessages(['columns' => ['This column does not exist: '.implode(', ', $unknown).'.']]);
        $missing = array_diff(SampleColumns::REQUIRED, array_keys($columns));
        $missing === [] || throw ValidationException::withMessages(['columns' => ['Choose a column for: '.implode(', ', $missing).'.']]);
    }
}
