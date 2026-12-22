<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\HealthService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/health
 *
 * 200 when the API and its database are reachable, 503 otherwise.
 * Used by the frontend, monitoring and load balancers.
 */
class HealthController extends Controller
{
    public function __invoke(HealthService $health): JsonResponse
    {
        ['healthy' => $healthy, 'checks' => $checks] = $health->check();

        $data = [
            'application' => config('app.name'),
            'version' => config('metalindex.version'),
            'status' => $healthy ? 'healthy' : 'degraded',
            'api_version' => config('metalindex.api.version'),
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ];

        return $healthy
            ? ApiResponse::success($data, 'MetalIndex API is running successfully')
            : ApiResponse::error('MetalIndex API is running with degraded services', 503, data: $data);
    }
}
