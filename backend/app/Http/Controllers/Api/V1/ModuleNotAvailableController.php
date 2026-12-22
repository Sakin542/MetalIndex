<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Placeholder for the research modules (projects, samples, ...) that later
 * steps implement. The routes already sit behind auth:sanctum + verified, so
 * guests get 401 and unverified users 403 today; signed-in, verified users get
 * 501 until the module exists.
 */
class ModuleNotAvailableController extends Controller
{
    public function __invoke(string $module): JsonResponse
    {
        return ApiResponse::error("The {$module} module is not available yet.", 501);
    }
}
