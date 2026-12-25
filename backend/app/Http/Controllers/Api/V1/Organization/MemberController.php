<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\ChangeMemberRoleRequest;
use App\Http\Requests\Organization\ListMembersRequest;
use App\Http\Resources\Organization\MemberResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Repositories\OrganizationRepository;
use App\Services\Organizations\MembershipService;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/organizations/{organization}/members */
class MemberController extends Controller
{
    public function __construct(private readonly MembershipService $members) {}

    public function index(ListMembersRequest $request, Organization $organization, OrganizationRepository $repository): JsonResponse
    {
        return ApiResponse::paginated(
            $repository->members(OrganizationAccess::current($request), $request->filters())->paginate($request->perPage())->withQueryString(),
            MemberResource::class,
            'Members retrieved successfully',
        );
    }

    public function show(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        // The same people as in the list.
        abort_unless($member->isActive() || OrganizationAccess::current($request)->seesMemberDetails(), 404);

        return $this->respond($member, 'Member retrieved successfully');
    }

    public function changeRole(ChangeMemberRoleRequest $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        $member = $this->members->changeRole($request->user(), $member, $request->role());

        return $this->respond($member, "{$member->user->name} is now {$request->role()->label()}.");
    }

    public function moveDepartment(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        $id = $request->validate(['department_id' => ['present', 'nullable', 'integer', 'min:1']])['department_id'];
        $member = $this->members->moveDepartment($request->user(), $member, $id === null ? null : (int) $id);

        return $this->respond($member, 'The main department was changed.');
    }

    public function suspend(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        return $this->respond($this->members->suspend($request->user(), $member), 'The membership is suspended.');
    }

    public function reactivate(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        return $this->respond($this->members->reactivate($request->user(), $member), 'The membership is active again.');
    }

    public function destroy(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        $member = $this->members->remove($request->user(), $member);

        return ApiResponse::success(null, "{$member->user->name} was removed. Their past work is kept.");
    }

    private function respond(OrganizationMember $member, string $message): JsonResponse
    {
        return ApiResponse::success(['member' => (new MemberResource($member->load(['user', 'department', 'teams'])))->resolve()], $message);
    }
}
