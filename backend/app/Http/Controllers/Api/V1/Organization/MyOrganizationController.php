<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\Organization\SupportVisitResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Repositories\OrganizationRepository;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\AcrossOrganizations;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/auth/organizations: the organizations of the signed-in user, and the one they work in now. */
class MyOrganizationController extends Controller
{
    public function __construct(private readonly OrganizationRepository $repository) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberships = $this->repository->membershipsOf($user);
        $current = $memberships->firstWhere('organization_id', $user->organization_id) ?? $memberships->first();
        $visit = $user->hasPermission('organizations.view') ? AcrossOrganizations::supportVisitOf($user) : null;

        return ApiResponse::success([
            'current_organization_id' => $current?->organization_id,
            'organizations' => $memberships->map(fn (OrganizationMember $m) => [
                'id' => $m->organization->id,
                'name' => $m->organization->name,
                'code' => $m->organization->code,
                'status' => $m->organization->status->value,
                'logo_url' => $m->organization->logoUrl(),
                'role' => $m->role->value,
                'role_label' => $m->role->label(),
            ])->all(),
            'support_visit' => $visit === null ? null : (new SupportVisitResource($visit))->resolve(),
        ], 'Your organizations were retrieved successfully');
    }

    /** Only remembers the choice. Access is checked for every request, whatever is stored here. */
    public function switch(Request $request): JsonResponse
    {
        $id = (int) $request->validate(['organization_id' => ['required', 'integer', 'min:1']])['organization_id'];

        $organization = Organization::query()->find($id);

        if ($organization === null || OrganizationAccess::for($request->user(), $organization)->membership === null) {
            throw (new ModelNotFoundException)->setModel(Organization::class, [$id]);
        }

        $request->user()->forceFill(['organization_id' => $id])->save();

        return ApiResponse::success(['current_organization_id' => $id], 'Organization changed');
    }
}
