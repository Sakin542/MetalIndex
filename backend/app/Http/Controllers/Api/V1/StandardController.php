<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Standard\ListStandardsRequest;
use App\Http\Requests\Standard\StoreStandardRequest;
use App\Http\Requests\Standard\UpdateStandardRequest;
use App\Http\Resources\StandardResource;
use App\Http\Responses\ApiResponse;
use App\Models\Standard;
use App\Services\StandardService;
use Illuminate\Http\JsonResponse;

/**
 * /api/v1/standards: guideline limits and background values per metal.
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

    public function store(StoreStandardRequest $request): JsonResponse
    {
        $standard = $this->standards->create($request->validated());

        return ApiResponse::created(new StandardResource($standard), 'Standard created successfully');
    }

    public function show(Standard $standard): JsonResponse
    {
        return ApiResponse::success(
            new StandardResource($standard->load('metal')),
            'Standard retrieved successfully',
        );
    }

    public function update(UpdateStandardRequest $request, Standard $standard): JsonResponse
    {
        $standard = $this->standards->update($standard, $request->validated());

        return ApiResponse::success(new StandardResource($standard), 'Standard updated successfully');
    }

    public function destroy(Standard $standard): JsonResponse
    {
        $this->standards->delete($standard);

        return ApiResponse::success(null, 'Standard deleted successfully');
    }
}
