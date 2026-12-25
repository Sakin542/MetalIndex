<?php

namespace App\Http\Controllers\Api\V1\Access;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ListRoleRequestsRequest;
use App\Http\Requests\Access\ReviewRoleRequestRequest;
use App\Http\Requests\Access\StoreRoleRequestRequest;
use App\Http\Resources\RoleRequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\RoleRequest;
use App\Services\Access\RoleRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleRequestController extends Controller
{
    private const RELATIONS = ['user', 'currentRole', 'requestedRole', 'reviewer'];

    public function __construct(private readonly RoleRequestService $service) {}

    /** GET /role-requests (reviewers) */
    public function index(ListRoleRequestsRequest $request): JsonResponse
    {
        $page = RoleRequest::query()->with(self::RELATIONS)
            ->when($request->filters()['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->latest('id')->paginate($request->perPage())->withQueryString();

        return ApiResponse::paginated($page, RoleRequestResource::class, 'Role requests retrieved successfully');
    }

    public function approve(ReviewRoleRequestRequest $request, RoleRequest $roleRequest): JsonResponse
    {
        $roleRequest = $this->service->approve($request->user(), $roleRequest, $request->validated('note'));

        return ApiResponse::success(new RoleRequestResource($roleRequest->load(self::RELATIONS)), 'The request was approved. The new role applies right away.');
    }

    public function reject(ReviewRoleRequestRequest $request, RoleRequest $roleRequest): JsonResponse
    {
        $roleRequest = $this->service->reject($request->user(), $roleRequest, $request->validated('note'));

        return ApiResponse::success(new RoleRequestResource($roleRequest->load(self::RELATIONS)), 'The request was rejected.');
    }

    /** GET /auth/role-requests: own requests and the roles one may ask for. */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $requests = RoleRequest::query()->with(['currentRole', 'requestedRole', 'reviewer'])
            ->where('user_id', $user->getKey())->latest('id')->limit(20)->get();

        return ApiResponse::success([
            'requests' => RoleRequestResource::collection($requests)->resolve(),
            'requestable_roles' => array_map(
                fn (UserRole $role) => ['value' => $role->value, 'label' => $role->label(), 'description' => $role->description()],
                $user->can('role_requests.create') ? ($user->primaryRole() ?? UserRole::Viewer)->requestable() : [],
            ),
        ], 'Role requests retrieved successfully');
    }

    /** POST /auth/role-requests */
    public function store(StoreRoleRequestRequest $request): JsonResponse
    {
        $roleRequest = $this->service->create($request->user(), $request->role(), $request->validated('reason'));

        return ApiResponse::created(
            new RoleRequestResource($roleRequest->load(['currentRole', 'requestedRole', 'reviewer'])),
            'Your request was sent to the administrators.',
        );
    }
}
