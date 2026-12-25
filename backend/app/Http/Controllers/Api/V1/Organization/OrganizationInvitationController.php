<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ListInvitationsRequest;
use App\Http\Requests\Organization\InviteMemberRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Models\UserInvitation;
use App\Repositories\OrganizationRepository;
use App\Services\Access\InvitationService;
use App\Services\Organizations\OrganizationInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/organizations/{organization}/invitations. Opening and accepting a link: Access\InvitationController. */
class OrganizationInvitationController extends Controller
{
    public function __construct(private readonly OrganizationInvitationService $invitations) {}

    public function index(ListInvitationsRequest $request, Organization $organization, OrganizationRepository $repository): JsonResponse
    {
        return ApiResponse::paginated(
            $repository->invitations($organization, $request->filters())->paginate($request->perPage())->withQueryString(),
            InvitationResource::class,
            'Invitations retrieved successfully',
        );
    }

    public function store(InviteMemberRequest $request, Organization $organization): JsonResponse
    {
        $departmentId = $request->validated('department_id');
        ['invitation' => $invitation, 'email_sent' => $sent] = $this->invitations->invite(
            $request->user(), $organization, $request->validated('email'), $request->role(), $departmentId === null ? null : (int) $departmentId,
        );

        return ApiResponse::created(
            ['invitation' => $this->present($invitation), 'email_sent' => $sent],
            $sent ? "Invitation sent to {$invitation->email}." : InvitationService::NOT_SENT,
        );
    }

    public function resend(Request $request, Organization $organization, UserInvitation $invitation): JsonResponse
    {
        $sent = $this->invitations->resend($request->user(), $invitation);

        return ApiResponse::success(
            ['invitation' => $this->present($invitation->refresh()), 'email_sent' => $sent],
            $sent ? "A new link was sent to {$invitation->email}. The old link no longer works." : InvitationService::NOT_SENT,
        );
    }

    public function cancel(Request $request, Organization $organization, UserInvitation $invitation): JsonResponse
    {
        $invitation = $this->invitations->cancel($request->user(), $invitation);

        return ApiResponse::success(['invitation' => $this->present($invitation)], 'The invitation was cancelled. Its link no longer works.');
    }

    /** @return array<string, mixed> */
    private function present(UserInvitation $invitation): array
    {
        return (new InvitationResource($invitation->load(['role', 'inviter', 'department'])))->resolve();
    }
}
