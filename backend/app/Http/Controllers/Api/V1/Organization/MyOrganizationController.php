<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Enums\OrganizationRole;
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

/** /api/v1/auth/organizations: the organizations the signed-in user can open, and the one they work in now. */
class MyOrganizationController extends Controller
{
    public function __construct(private readonly OrganizationRepository $repository) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberships = $this->repository->membershipsOf($user);
        $visit = $user->hasPermission('organizations.view') ? AcrossOrganizations::supportVisitOf($user) : null;
        $admin = $user->isAdmin();
        $rows = $memberships->map(fn (OrganizationMember $m) => $this->row($m->organization, $admin ? OrganizationRole::Owner : $m->role, $admin));
        if ($admin) {
            // Every other organization too; the visited one is listed as a visit.
            // shortcut: all of them in one answer, page the switcher when there are hundreds.
            $others = Organization::query()->whereKeyNot([...$memberships->pluck('organization_id'), $visit?->organization_id ?? 0])->orderBy('name')->get();
            $rows = $rows->toBase()->concat($others->map(fn (Organization $o) => $this->row($o, OrganizationRole::Owner, true, false)));
        }
        $current = $rows->firstWhere('id', $user->organization_id) ?? $rows->first();

        return ApiResponse::success([
            'current_organization_id' => $current['id'] ?? null,
            'organizations' => $rows->all(),
            'support_visit' => $visit === null ? null : (new SupportVisitResource($visit))->resolve(),
        ], 'Your organizations were retrieved successfully');
    }

    /** @return array<string, mixed> */
    private function row(Organization $organization, OrganizationRole $role, bool $admin, bool $member = true): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'code' => $organization->code,
            'status' => $organization->status->value,
            'logo_url' => $organization->logoUrl(),
            'role' => $role->value,
            'role_label' => $admin ? 'Administrator' : $role->label(),
            'is_member' => $member,
        ];
    }

    /** Only remembers the choice. Access is checked for every request, whatever is stored here. */
    public function switch(Request $request): JsonResponse
    {
        $id = (int) $request->validate(['organization_id' => ['required', 'integer', 'min:1']])['organization_id'];

        $organization = Organization::query()->find($id);

        $access = $organization === null ? null : OrganizationAccess::for($request->user(), $organization);

        if ($access === null || ($access->membership === null && ! $access->administers)) {
            throw (new ModelNotFoundException)->setModel(Organization::class, [$id]);
        }

        $request->user()->forceFill(['organization_id' => $id])->save();

        return ApiResponse::success(['current_organization_id' => $id], 'Organization changed');
    }
}
