<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Projects that an earlier version of MetalIndex saved in the browser. Each one is imported once. */
class ProjectImport
{
    public const MAX = 100;

    public function __construct(private readonly ProjectService $projects, private readonly ProjectHistory $history) {}

    /**
     * Every row stands alone: a broken one is reported and does not stop the others.
     *
     * @param  list<mixed>  $rows
     * @return list<array{index: int, id: string|null, result: string, errors: list<string>, project: array{id: int, name: string, project_code: string}|null}>
     */
    public function run(User $actor, array $rows, bool $preview): array
    {
        $results = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $id = is_array($row) && is_scalar($row['id'] ?? null) ? mb_substr((string) $row['id'], 0, 200) : null;
            $errors = $this->errors($row);
            $key = $errors === [] ? $this->key($actor, $row) : null;
            if ($key !== null && isset($seen[$key])) {
                $errors = ['This project is in the list twice.'];
            }
            $existing = $errors === [] ? $this->existing($key) : null;
            $project = $existing;

            if ($errors === [] && $existing === null && ! $preview) {
                $project = $this->import($actor, $row, $key);
            }
            $key === null || $seen[$key] = true;
            $results[] = [
                'index' => $index, 'id' => $id, 'errors' => $errors,
                'result' => match (true) {
                    $errors !== [] => 'invalid', $existing !== null => 'exists', $preview => 'ready', default => 'imported',
                },
                'project' => $project?->only(['id', 'name', 'project_code']),
            ];
        }

        return $results;
    }

    /** @return list<string> */
    private function errors(mixed $row): array
    {
        if (! is_array($row)) {
            return ['This record is damaged and cannot be read.'];
        }
        $check = Validator::make($row, [
            'id' => ['required', 'string', 'max:200'], 'name' => ['required', 'string', 'max:255'], 'location' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:50'], 'startDate' => ['nullable', 'date_format:Y-m-d'], 'description' => ['nullable', 'string', 'max:5000'],
        ], ['name.required' => 'The project has no name.', 'startDate.date_format' => 'The start date is not a valid date.'], ['startDate' => 'start date']);

        return $check->errors()->all();
    }

    /** The same person, browser record and name always give the same key. */
    private function key(User $actor, array $row): string
    {
        return hash('sha256', implode('|', [$actor->getKey(), $row['id'], trim($row['name'])]));
    }

    private function existing(string $key): ?Project
    {
        return Project::query()->withTrashed()->where('import_key', $key)->first();
    }

    /** As a draft: the old records have no objectives, so they cannot be active yet. */
    private function import(User $actor, array $row, string $key): Project
    {
        return DB::transaction(function () use ($actor, $row, $key) {
            $status = ($row['status'] ?? '') === '' ? '' : " It was \"{$row['status']}\" there.";
            $project = $this->projects->create($actor, ['name' => trim($row['name']), 'description' => $row['description'] ?? null, 'start_date' => $row['startDate'] ?? null],
                $key, 'project_imported', "Imported from the browser of {$actor->name}.{$status}");

            if (trim($row['location'] ?? '') !== '') {
                $area = (new ProjectStudyArea)->fill(['name' => trim($row['location'])]);
                $area->project_id = $project->id;
                $this->history->save($project, $area, 'study_area_added', "Described the study area {$area->name}");
            }

            return $project;
        });
    }
}
