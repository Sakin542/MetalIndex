<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Metal\ListMetalsRequest;
use App\Http\Requests\Metal\SaveMetalRequest;
use App\Http\Resources\MetalResource;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Repositories\MetalRepository;
use App\Services\Metals\MetalHistory;
use App\Services\MetalService;
use App\Support\Metals\MetalAction;
use App\Support\Metals\MetalForm;
use App\Support\Metals\PeriodicTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/metals: the standard metals. Everybody reads them, also without an account; the
 * platform administrator changes them. Metals of an organization: OrganizationMetalController.
 */
class MetalController extends Controller
{
    public function __construct(private readonly MetalService $metals, private readonly MetalRepository $list) {}

    public function index(ListMetalsRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->list->paginate($request->filters(), $request->perPage()), MetalResource::class, 'Metals retrieved successfully');
    }

    /** What the form of a standard metal offers, with the 118 elements. */
    public function form(): JsonResponse
    {
        return ApiResponse::success([...MetalForm::options(), 'elements' => PeriodicTable::all()]);
    }

    public function show(HeavyMetal $metal): JsonResponse
    {
        return $this->answer($metal, 'Metal retrieved successfully');
    }

    public function store(SaveMetalRequest $request): JsonResponse
    {
        $metal = $this->metals->create($request->user(), $request->metal());

        return ApiResponse::created(new MetalResource($metal->load(['values', 'parent', 'forms'])), 'Metal created successfully');
    }

    public function update(SaveMetalRequest $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->update($request->user(), $metal, $request->metal()), 'Metal updated successfully');
    }

    public function archive(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->archive($request->user(), $metal, MetalAction::values($request, true)), 'Metal archived.');
    }

    public function restore(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->restore($request->user(), $metal, MetalAction::values($request, true)), 'Metal restored.');
    }

    /** Always refused: standard metals are never deleted. */
    public function destroy(Request $request, HeavyMetal $metal): JsonResponse
    {
        $this->metals->delete($request->user(), $metal, []);

        return ApiResponse::success(null, 'Metal deleted successfully');
    }

    public function history(HeavyMetal $metal, MetalHistory $history): JsonResponse
    {
        return ApiResponse::success($history->of($metal));
    }

    private function answer(HeavyMetal $metal, string $message): JsonResponse
    {
        return ApiResponse::success(new MetalResource($metal->load(['values', 'parent', 'forms', 'standardLimits.standard'])), $message);
    }
}
