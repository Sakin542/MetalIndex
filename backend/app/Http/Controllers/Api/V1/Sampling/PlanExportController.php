<?php

namespace App\Http\Controllers\Api\V1\Sampling;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Resources\Sampling\VisitResource;
use App\Http\Responses\ApiResponse;
use App\Models\SamplingPlan;
use App\Services\Projects\ProjectHistory;
use App\Services\Sampling\PlanFiles;
use App\Services\Sampling\PlanMap;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** GET /sampling-plans/{plan}/export?format= */
class PlanExportController extends ResearchController
{
    private const FORMATS = ['csv' => 'the points as CSV', 'geojson' => 'the points as GeoJSON', 'gpx' => 'the points as GPX', 'ics' => 'the visits as iCalendar', 'txt' => 'the method summary', 'sheet' => 'the field sheet'];

    /** The answer is made before the log is written, so a failed export is not in the history. */
    public function __invoke(Request $request, SamplingPlan $plan, PlanFiles $files, PlanMap $map, ProjectHistory $history): Response
    {
        $format = $request->validate(['format' => ['required', Rule::in(array_keys(self::FORMATS))]])['format'];
        $answer = match ($format) {
            'csv' => $files->csv($plan), 'geojson' => $files->geojson($plan), 'gpx' => $files->gpx($plan), 'txt' => $files->methodFile($plan),
            'ics' => $files->calendar($plan, $this->access()->seesInternal($plan->project_id)),
            // The page prints itself in the browser from this.
            'sheet' => ApiResponse::success([
                'plan' => ['id' => $plan->id, 'name' => $plan->name, 'version_number' => $plan->version_number, 'status' => $plan->status->value, 'method' => $plan->method->value, 'project' => $plan->project->only(['name', 'project_code'])],
                'map' => $map->of($plan), 'reasons' => $plan->points()->pluck('reason', 'id'),
                'visits' => VisitResource::rows($request, $plan->visits()->with(VisitResource::WITH)->orderBy('start_date')->orderBy('id')->get()),
            ]),
        };
        // A support visit only reads, and reading leaves no entry here.
        $this->access()->organization->support !== null || $history->add($plan, 'plan_exported', 'Exported '.self::FORMATS[$format]." of {$plan->name}");

        return $answer;
    }
}
