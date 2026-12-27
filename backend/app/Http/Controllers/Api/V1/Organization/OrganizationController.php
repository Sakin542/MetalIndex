<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\ChangeOrganizationStatusRequest;
use App\Http\Requests\Organization\InviteMemberRequest;
use App\Http\Requests\Organization\ListPageRequest;
use App\Http\Requests\Organization\ListOrganizationsRequest;
use App\Http\Requests\Organization\SaveOrganizationRequest;
use App\Http\Requests\Organization\TransferOwnershipRequest;
use App\Http\Requests\Organization\UploadLogoRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Organization\OrganizationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Repositories\OrganizationRepository;
use App\Services\Organizations\MembershipService;
use App\Services\Organizations\OrganizationInvitationService;
use App\Services\Organizations\OrganizationService;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Organizations\OrganizationAccess;
use App\Support\PrivateImages;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /api/v1/organizations: the organization itself. Routes check the policy
 * (App\Policies\OrganizationPolicy); the services check again inside their lock.
 */
class OrganizationController extends Controller
{
    public function __construct(
        private readonly OrganizationRepository $repository,
        private readonly OrganizationService $organizations,
        private readonly OrganizationSettingsService $settings,
    ) {}

    public function index(ListOrganizationsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->repository->organizations($request->filters(), $request->perPage()),
            OrganizationResource::class,
            'Organizations retrieved successfully',
        );
    }

    public function store(SaveOrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->create($request->user(), $request->validated());

        return ApiResponse::created($this->present($request, $organization), "{$organization->name} was created. Assign an Owner next.");
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        return ApiResponse::success($this->present($request, $organization), 'Organization retrieved successfully');
    }

    /** GET /organizations/{organization}/usage */
    public function usage(Organization $organization): JsonResponse
    {
        return ApiResponse::success($this->repository->usage($organization), 'Usage retrieved successfully');
    }

    public function update(SaveOrganizationRequest $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->update($request->user(), $organization, $request->validated());

        return ApiResponse::success($this->present($request, $organization), 'The organization was saved.');
    }

    /** GET /organizations/{organization}/overview */
    public function overview(Request $request): JsonResponse
    {
        return ApiResponse::success($this->repository->counts(OrganizationAccess::current($request)), 'Overview retrieved successfully');
    }

    /** GET /organizations/{organization}/activity */
    public function activity(ListPageRequest $request, Organization $organization): JsonResponse
    {
        return ApiResponse::paginated(
            $this->repository->activity($organization)->paginate($request->perPage())->withQueryString(),
            OrganizationActivityResource::class,
            'Activity retrieved successfully',
        );
    }

    /** GET /organizations/{organization}/roles: the read-only matrix. */
    public function roles(): JsonResponse
    {
        return ApiResponse::success([
            'roles' => array_map(fn (OrganizationRole $role) => [
                'value' => $role->value, 'label' => $role->label(), 'description' => $role->description(),
                'permissions' => array_column($role->permissions(), 'value'),
            ], OrganizationRole::cases()),
            'permissions' => array_map(fn (OrganizationPermission $permission) => [
                'value' => $permission->value, 'label' => $permission->label(), 'description' => $permission->description(),
            ], OrganizationPermission::cases()),
        ], 'Roles retrieved successfully');
    }

    public function suspend(ChangeOrganizationStatusRequest $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->suspend($request->user(), $organization, $request->validated('reason'));

        return ApiResponse::success($this->present($request, $organization), 'The organization is suspended. Its members have no access until you restore it.');
    }

    public function archive(ChangeOrganizationStatusRequest $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->archive($request->user(), $organization, $request->validated('reason'));

        return ApiResponse::success($this->present($request, $organization), 'The organization is archived. All data is kept.');
    }

    public function restore(Request $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->restore($request->user(), $organization);

        return ApiResponse::success($this->present($request, $organization), 'The organization is active again.');
    }

    /** POST /organizations/{organization}/owner: the first Owner, by a platform Admin. */
    public function assignOwner(InviteMemberRequest $request, Organization $organization, OrganizationInvitationService $invitations): JsonResponse
    {
        $email = $request->validated('email');
        ['invitation' => $invitation, 'email_sent' => $sent] = $invitations->assignFirstOwner($request->user(), $organization, $email);

        return $invitation === null
            ? ApiResponse::success(null, "{$email} is now the Owner.")
            : ApiResponse::created(['email_sent' => $sent], $sent
                ? "An invitation was sent to {$email}. They become the Owner when they accept it."
                : 'The invitation was saved, but the email could not be sent. Assign the Owner again in a few minutes.');
    }

    public function transferOwnership(TransferOwnershipRequest $request, Organization $organization, MembershipService $members): JsonResponse
    {
        $members->transferOwnership($request->user(), $organization, $request->integer('member_id'));

        return ApiResponse::success($this->present($request, $organization), 'The ownership was transferred. You are now Organization Admin.');
    }

    public function leave(Request $request, Organization $organization, MembershipService $members): JsonResponse
    {
        $members->leave($request->user(), $organization);

        return ApiResponse::success(null, "You left {$organization->name}.");
    }

    // Logo ----------------------------------------------------------------------

    public function logo(Organization $organization): StreamedResponse
    {
        return PrivateImages::response($organization->logo_path);
    }

    public function uploadLogo(UploadLogoRequest $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->storeLogo($request->user(), $organization, $request->file('logo'));

        return ApiResponse::success($this->present($request, $organization), 'The logo was saved.');
    }

    public function deleteLogo(Request $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->deleteLogo($request->user(), $organization);

        return ApiResponse::success($this->present($request, $organization), 'The logo was removed.');
    }

    /** @return array{organization: array<string, mixed>} */
    private function present(Request $request, Organization $organization): array
    {
        // Read again: the change may have changed what this person can do.
        $access = OrganizationAccess::for($request->user(), $organization);
        $hasOwner = TenantContext::current()->run($organization, fn () => $organization->activeOwners()->exists());
        $profile = [...(new OrganizationResource($organization))->resolve($request), 'has_owner' => $hasOwner];

        // A platform administrator who acts from the list sees no more than the list shows.
        return ['organization' => ! $access->isInside() ? $profile : [
            ...$profile,
            'my_role' => $access->role()?->value,
            'my_role_label' => $access->administers ? 'Administrator' : $access->role()?->label(),
            'is_member' => $access->membership !== null,
            'permissions' => $access->permissions(),
            'can_create_teams' => $access->checkCreateTeams()->allowed(),
            'head_of' => $access->headOf(),
            // Own choice first, then the organization, then the platform default.
            'preferences' => [...$this->settings->preferences($organization), ...array_filter($request->user()->ownPreferences())],
        ]];
    }
}
