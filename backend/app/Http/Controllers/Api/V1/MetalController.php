<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Metal\ListMetalsRequest;
use App\Http\Requests\Metal\StoreMetalRequest;
use App\Http\Requests\Metal\UpdateMetalRequest;
use App\Http\Resources\MetalResource;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Services\MetalService;
use Illuminate\Http\JsonResponse;

/**
 * /api/v1/metals: catalogue of heavy metals and metalloids (heavy_metals table).
 */
class MetalController extends Controller
{
    public function __construct(private readonly MetalService $metals) {}

    public function index(ListMetalsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->metals->list($request->filters(), $request->perPage()),
            MetalResource::class,
            'Metals retrieved successfully',
        );
    }

    public function store(StoreMetalRequest $request): JsonResponse
    {
        $metal = $this->metals->create($request->validated());

        return ApiResponse::created(new MetalResource($metal), 'Metal created successfully');
    }

    public function show(HeavyMetal $metal): JsonResponse
    {
        return ApiResponse::success(
            new MetalResource($metal->load('standardLimits.standard')),
            'Metal retrieved successfully',
        );
    }

    public function update(UpdateMetalRequest $request, HeavyMetal $metal): JsonResponse
    {
        $metal = $this->metals->update($metal, $request->validated());

        return ApiResponse::success(new MetalResource($metal), 'Metal updated successfully');
    }

    public function destroy(HeavyMetal $metal): JsonResponse
    {
        $this->metals->delete($metal);

        return ApiResponse::success(null, 'Metal deleted successfully');
    }
}
