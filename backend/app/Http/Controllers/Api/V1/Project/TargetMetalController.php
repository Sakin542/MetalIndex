<?php

namespace App\Http\Controllers\Api\V1\Project;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Rules\MetalChoice;
use App\Services\Metals\TargetMetals;
use App\Services\Projects\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** /api/v1/projects/{project}/target-metals: projects.target_metals, with what it means for the samples. */
class TargetMetalController extends Controller
{
    public function __construct(private readonly TargetMetals $targets) {}

    public function show(Project $project): JsonResponse
    {
        return ApiResponse::success([...$this->targets->of($project), 'can_update' => Gate::allows('update', $project)]);
    }

    /** {metal_ids, version, confirm_removal?} */
    public function update(Request $request, Project $project, ProjectService $projects): JsonResponse
    {
        $values = $request->validate([
            'metal_ids' => ['present', 'array', 'list', 'max:50', MetalChoice::active($project->target_metals ?? [])], 'metal_ids.*' => ['integer', 'distinct'],
            'version' => ['required', 'integer'], 'confirm_removal' => ['sometimes', 'boolean'],
        ]);
        $project = $projects->update($request->user(), $project, ['target_metals' => array_map(intval(...), $values['metal_ids'])], (int) $values['version'], false, (bool) ($values['confirm_removal'] ?? false));

        return ApiResponse::success([...$this->targets->of($project), 'can_update' => true], 'Target metals saved.');
    }
}
