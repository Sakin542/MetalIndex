<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\Organization\SupportVisitResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Services\Organizations\SupportAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Visits of platform administrators. The running one is part of GET /auth/organizations. */
class SupportAccessController extends Controller
{
    public function __construct(private readonly SupportAccessService $visits) {}

    /** POST /organizations/{organization}/support-access */
    public function store(Request $request, Organization $organization): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']])['reason'];
        $visit = $this->visits->start($request->user(), $organization, $reason);

        return ApiResponse::created(['support_visit' => (new SupportVisitResource($visit))->resolve()], "You are now visiting {$organization->name}. Its Owner can see this.");
    }

    /** DELETE /support-access */
    public function destroy(Request $request): JsonResponse
    {
        $this->visits->endCurrent($request->user());

        return ApiResponse::success(null, 'The visit has ended.');
    }
}
