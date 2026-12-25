<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\ListGroupsRequest;
use App\Http\Requests\Organization\SaveDepartmentRequest;
use App\Http\Resources\Organization\DepartmentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Department;
use App\Models\Organization;
use App\Repositories\OrganizationRepository;
use App\Services\Organizations\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/organizations/{organization}/departments */
class DepartmentController extends Controller
{
    public function __construct(
        private readonly DepartmentService $departments,
        private readonly OrganizationRepository $repository,
    ) {}

    public function index(ListGroupsRequest $request, Organization $organization): JsonResponse
    {
        return ApiResponse::paginated(
            $this->repository->departments($organization, $request->filters(), $request->perPage()),
            DepartmentResource::class,
            'Departments retrieved successfully',
        );
    }

    public function store(SaveDepartmentRequest $request, Organization $organization): JsonResponse
    {
        $department = $this->departments->create($request->user(), $organization, $request->validated());

        return ApiResponse::created($this->present($organization, $department), "The department {$department->name} was created.");
    }

    public function show(Organization $organization, Department $department): JsonResponse
    {
        return ApiResponse::success($this->present($organization, $department), 'Department retrieved successfully');
    }

    public function update(SaveDepartmentRequest $request, Organization $organization, Department $department): JsonResponse
    {
        $department = $this->departments->update($request->user(), $department, $request->validated());

        return ApiResponse::success($this->present($organization, $department), 'The department was saved.');
    }

    public function archive(Request $request, Organization $organization, Department $department): JsonResponse
    {
        $department = $this->departments->archive($request->user(), $department);

        return ApiResponse::success($this->present($organization, $department), 'The department is archived.');
    }

    public function restore(Request $request, Organization $organization, Department $department): JsonResponse
    {
        $department = $this->departments->restore($request->user(), $department);

        return ApiResponse::success($this->present($organization, $department), 'The department is active again.');
    }

    /** @return array{department: array<string, mixed>} */
    private function present(Organization $organization, Department $department): array
    {
        return ['department' => (new DepartmentResource($this->repository->department($organization, $department)))->resolve()];
    }
}
