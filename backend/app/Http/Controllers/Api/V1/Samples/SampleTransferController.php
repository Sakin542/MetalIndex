<?php

namespace App\Http\Controllers\Api\V1\Samples;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Samples\ListSamplesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleImport;
use App\Models\User;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleFiles;
use App\Support\Csv;
use App\Support\CsvFile;
use App\Support\Samples\SampleColumns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Samples as CSV files, in and out. */
class SampleTransferController extends ResearchController
{
    private const MAX_EXPORT = 10000;

    public function template(): StreamedResponse
    {
        return Csv::download('samples-template.csv', SampleColumns::fields(), []);
    }

    /** The same rows and filters as the list. */
    public function export(ListSamplesRequest $request, HoldingTimes $holding): StreamedResponse
    {
        $this->requireView('samples.view');
        // Read before the answer starts: the organization is only set during the request.
        $found = $request->rows()->with([
            'project:id,organization_id,project_code', 'samplingSite' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'site_code', 'site_name']), 'collector:id,name', 'original:id,organization_id,sample_code', 'containers', 'readings',
        ])->limit(self::MAX_EXPORT)->get();
        $people = User::query()->whereKey($found->pluck('team_member_ids')->flatten()->filter()->unique())->pluck('name', 'id')->all();
        $rows = $found->map(fn (Sample $s) => SampleColumns::row($s, $this->access()->seesInternal($s->project_id), $people, $holding->notSetFor($s)));
        $this->activity->log('samples', 'samples_exported', "Exported {$rows->count()} samples as CSV");

        return Csv::download('samples-'.now()->toDateString().'.csv', SampleColumns::exported(), $rows);
    }

    /**
     * POST /samples/import {project_id, file, columns?: {field: column}, preview}. Without
     * columns they are guessed; when a needed one is not found, the answer only has the
     * header to choose from. Without preview the import starts.
     */
    public function import(Request $request, SampleFiles $files): JsonResponse
    {
        $project = Project::query()->visibleTo($this->user())->findOrFail($request->validate(['project_id' => ['required', 'integer']])['project_id']);
        Gate::authorize('create', (new SampleImport)->fill(['project_id' => $project->id]));
        $request->validate([
            'preview' => ['sometimes', 'boolean'], 'file' => ['required', 'file', 'extensions:csv,txt', 'max:'.config('metalindex.uploads.max_kb')],
            'columns' => ['nullable', 'array'], 'columns.*' => ['nullable', 'string', 'max:255'],
        ], ['file.required' => 'Choose a CSV file.']);

        [$header, $rows] = CsvFile::read($request->file('file')->getRealPath(), SampleFiles::MAX);
        $columns = array_filter($request->input('columns') ?? SampleColumns::guess($header));
        $found = ['header' => $header, 'columns' => (object) $columns, 'fields' => SampleColumns::fields(), 'required' => SampleColumns::REQUIRED];
        if ($request->boolean('preview') && array_diff(SampleColumns::REQUIRED, array_keys($columns)) !== []) {
            return ApiResponse::success([...$found, 'rows' => [], 'counts' => null]);
        }
        SampleFiles::requireColumns($columns, $header);

        return $request->boolean('preview')
            ? ApiResponse::success([...$found, ...$files->preview($project, $rows, $columns)])
            : ApiResponse::success(self::row($files->start($this->user(), $project, $request->file('file'), count($rows), $columns)), 'Import started.', 202);
    }

    public function progress(SampleImport $import): JsonResponse
    {
        return ApiResponse::success(self::row($import));
    }

    public function cancel(SampleImport $import, SampleFiles $files): JsonResponse
    {
        return ApiResponse::success(self::row($files->cancel($this->user(), $import)), 'Import cancelled.');
    }

    /** @return array<string, mixed> */
    private static function row(SampleImport $import): array
    {
        return [...$import->only(['id', 'project_id', 'original_name', 'status', 'total', 'processed', 'imported', 'existing', 'refused']), 'problems' => $import->problems ?? [], 'open' => in_array($import->status, SampleImport::OPEN, true)];
    }
}
