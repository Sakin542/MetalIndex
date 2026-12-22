<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Standard\ListStandardsRequest;
use App\Http\Resources\StandardResource;
use App\Http\Responses\ApiResponse;
use App\Models\Standard;
use App\Services\StandardService;
use Illuminate\Http\JsonResponse;

/**
 * /api/v1/standards: published standards and reference-value sets, each with
 * its limits per metal. Read-only until the Standards Database phase adds
 * management endpoints.
 */
class StandardController extends Controller
{
    public function __construct(private readonly StandardService $standards) {}

    public function index(ListStandardsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->standards->list($request->filters(), $request->perPage()),
            StandardResource::class,
            'Standards retrieved successfully',
        );
    }

    public function show(Standard $standard): JsonResponse
    {
        return ApiResponse::success(
            new StandardResource($this->standards->withLimits($standard)),
            'Standard retrieved successfully',
        );
    }
}
