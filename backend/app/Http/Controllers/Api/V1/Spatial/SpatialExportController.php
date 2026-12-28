<?php

namespace App\Http\Controllers\Api\V1\Spatial;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Services\Access\ActivityLogger;
use App\Services\Spatial\SpatialAnalyses;
use App\Services\Spatial\SpatialFiles;
use App\Services\Spatial\SpatialMethodText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Files of one version. An exported version is never deleted. */
class SpatialExportController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly SpatialAnalyses $analyses)
    {
        parent::__construct($activity);
    }

    /** GET /spatial-analyses/{analysis}/export?format=&version= */
    public function show(Request $request, SpatialAnalysis $analysis, SpatialFiles $files): Response
    {
        $format = $request->validate(['format' => ['required', Rule::in(['csv', 'areas', 'geojson', 'geotiff', 'text'])]])['format'];
        $version = $this->version($request, $analysis);
        $file = match ($format) {
            'csv' => $files->sites($analysis, $version), 'areas' => $files->areas($analysis, $version), 'geojson' => $files->geojson($analysis, $version), 'geotiff' => $files->geotiff($analysis, $version), 'text' => $files->method($analysis, $version),
        };
        $this->exported($analysis, $version, $format);

        return $file;
    }

    /** POST /spatial-analyses/{analysis}/export {format: png|pdf, version}: the browser made the file; the answer has the text for it. */
    public function store(Request $request, SpatialAnalysis $analysis, SpatialMethodText $text): JsonResponse
    {
        $format = $request->validate(['format' => ['required', Rule::in(['png', 'pdf'])]])['format'];
        $version = $this->version($request, $analysis);
        $this->exported($analysis, $version, $format);

        return ApiResponse::success(['method' => $text->of($analysis, $version)], 'Export recorded.');
    }

    private function version(Request $request, SpatialAnalysis $analysis): SpatialAnalysisVersion
    {
        $this->access()->organization->support !== null || $this->requirePermission('gis.export');
        $number = $request->validate(['version' => ['nullable', 'integer', 'min:1']])['version'] ?? null;
        $version = $analysis->versions()->when($number === null, fn ($q) => $q->whereKey($analysis->current_version_id), fn ($q) => $q->where('number', $number))->firstOrFail();
        abort_if($version->isPreliminary() && ! $this->access()->seesInternal($analysis->project_id), 404);

        return $version;
    }

    /** The file is made before, so a failed export is not in the log. */
    private function exported(SpatialAnalysis $analysis, SpatialAnalysisVersion $version, string $format): void
    {
        $this->analyses->exported($this->user(), $analysis, $version, $format, keep: $this->access()->organization->support === null);
    }
}
