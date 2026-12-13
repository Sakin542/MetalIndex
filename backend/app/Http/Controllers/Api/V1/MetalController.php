<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Metal\ListMetalsRequest;
use App\Http\Requests\Metal\StoreMetalRequest;
use App\Http\Requests\Metal\UpdateMetalRequest;
use App\Http\Resources\MetalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Metal;
use App\Services\MetalService;
use Illuminate\Http\JsonResponse;

/**
 * /api/v1/metals: reference list of analysed metals.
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

    public function show(Metal $metal): JsonResponse
    {
        return ApiResponse::success(
            new MetalResource($metal->load('standards')),
            'Metal retrieved successfully',
        );
    }

    public function update(UpdateMetalRequest $request, Metal $metal): JsonResponse
    {
        $metal = $this->metals->update($metal, $request->validated());

        return ApiResponse::success(new MetalResource($metal), 'Metal updated successfully');
    }

    public function destroy(Metal $metal): JsonResponse
    {
        $this->metals->delete($metal);

        return ApiResponse::success(null, 'Metal deleted successfully');
    }
}
