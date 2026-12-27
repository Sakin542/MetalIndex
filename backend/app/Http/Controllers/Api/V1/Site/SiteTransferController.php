<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Site\ListSitesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Services\Sites\SiteImport;
use App\Support\Csv;
use App\Support\CsvFile;
use App\Support\Sites\SiteColumns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sites as files: CSV in, CSV and GeoJSON out. */
class SiteTransferController extends ResearchController
{
    public function template(): StreamedResponse
    {
        return Csv::download('sampling-sites-template.csv', array_keys(SiteColumns::FIELDS), []);
    }

    /** The same rows and filters as the list. */
    public function export(ListSitesRequest $request): StreamedResponse
    {
        $this->requireView('sampling_sites.view');
        $format = $request->validate(['format' => ['nullable', Rule::in(['csv', 'geojson'])]])['format'] ?? 'csv';
        // Read before the answer starts: the organization is only set during the request.
        $rows = $request->rows()->with(['project:id,project_code', 'creator:id,name', 'depths'])->limit(10000)->get()
            ->map(fn (SamplingSite $site) => SiteColumns::row($site, $this->access()->seesInternal($site->project_id)));
        $this->activity->log('sites', 'sites_exported', "Exported {$rows->count()} sampling sites as ".strtoupper($format));
        $name = 'sampling-sites-'.now()->toDateString();

        if ($format === 'csv') {
            return Csv::download("{$name}.csv", SiteColumns::exported(), $rows->map(array_values(...)));
        }
        $features = $rows->map(fn (array $row) => [
            // GeoJSON wants the longitude first.
            'type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float) $row['longitude'], (float) $row['latitude'], ...($row['elevation'] === null ? [] : [(float) $row['elevation']])]],
            'properties' => array_diff_key($row, ['latitude' => 0, 'longitude' => 0]),
        ])->all();

        return response()->streamDownload(function () use ($features) {
            echo json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, "{$name}.geojson", ['Content-Type' => 'application/geo+json']);
    }

    /**
     * POST /projects/{project}/sites/import
     * {file, columns?: {field: column}, preview}: a CSV file. Without columns they are guessed;
     *     when a needed one is not found, the answer only has the header to choose from.
     * {sites: [...], preview}: sites an earlier version saved in the browser.
     */
    public function import(Request $request, Project $project, SiteImport $import): JsonResponse
    {
        Gate::authorize('create', (new SamplingSite)->fill(['project_id' => $project->id]));
        $request->validate([
            'preview' => ['sometimes', 'boolean'],
            'sites' => ['required_without:file', 'array', 'list', 'max:'.SiteImport::MAX],
            'file' => ['required_without:sites', 'file', 'extensions:csv,txt', 'max:'.config('metalindex.uploads.max_kb')],
            'columns' => ['nullable', 'array'], 'columns.*' => ['nullable', 'string', 'max:255'],
        ], ['file.required_without' => 'Choose a CSV file.']);
        $preview = $request->boolean('preview');
        if ($request->has('sites')) {
            return ApiResponse::success($import->browser($request->user(), $project, $request->input('sites'), $preview));
        }

        [$header, $rows] = CsvFile::read($request->file('file')->getRealPath(), SiteImport::MAX);
        $columns = array_filter($request->input('columns') ?? SiteColumns::guess($header));
        $found = ['header' => $header, 'columns' => (object) $columns, 'fields' => array_keys(SiteColumns::FIELDS), 'required' => SiteColumns::REQUIRED];
        if ($preview && array_diff(SiteColumns::REQUIRED, array_keys($columns)) !== []) {
            return ApiResponse::success([...$found, 'rows' => [], 'counts' => null]);
        }
        SiteImport::requireColumns($columns, $header);

        return ApiResponse::success([...$found, ...$import->csv($request->user(), $project, $rows, $columns, $preview)]);
    }
}
