<?php

namespace App\Http\Controllers\Api\V1\Access;

use App\Http\Controllers\Controller;
use App\Http\Requests\Access\AcceptInvitationRequest;
use App\Http\Requests\Access\ListInvitationsRequest;
use App\Http\Requests\Access\StoreInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\UserInvitation;
use App\Services\Access\InvitationService;
use App\Services\Auth\AuthService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class InvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function index(ListInvitationsRequest $request): JsonResponse
    {
        $filters = $request->filters();

        $page = UserInvitation::query()->toPlatform()->with(['role', 'inviter'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->withStatus($status))
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where('email', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->latest('id')->paginate($request->perPage())->withQueryString();

        return ApiResponse::paginated($page, InvitationResource::class, 'Invitations retrieved successfully');
    }

    public function store(StoreInvitationRequest $request): JsonResponse
    {
        ['invitation' => $invitation, 'email_sent' => $sent] = $this->invitations
            ->invite($request->user(), $request->validated('email'), $request->role());

        return ApiResponse::created(
            ['invitation' => $this->present($invitation), 'email_sent' => $sent],
            $sent ? "Invitation sent to {$invitation->email}." : InvitationService::NOT_SENT,
        );
    }

    public function resend(Request $request, UserInvitation $invitation): JsonResponse
    {
        $sent = $this->invitations->resend($request->user(), $invitation);

        return ApiResponse::success(
            ['invitation' => $this->present($invitation->refresh()), 'email_sent' => $sent],
            $sent ? "A new link was sent to {$invitation->email}. The old link no longer works." : InvitationService::NOT_SENT,
        );
    }

    public function cancel(Request $request, UserInvitation $invitation): JsonResponse
    {
        $invitation = $this->invitations->cancel($request->user(), $invitation);

        return ApiResponse::success(['invitation' => $this->present($invitation)], 'The invitation was cancelled. Its link no longer works.');
    }

    /** POST /auth/invitations/lookup (public). POST keeps the token out of URLs and logs. */
    public function lookup(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:255']])['token'];
        $invitation = $this->invitations->find($token);

        return ApiResponse::success([
            'email' => $invitation->email,
            'role_label' => $invitation->organization_role?->label() ?? $invitation->role->name,
            // null: an invitation to MetalIndex itself.
            'organization' => $invitation->organization?->name,
            'has_account' => $this->invitations->hasAccount($invitation),
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ], 'Invitation retrieved successfully');
    }

    /** POST /auth/invitations/accept (public) */
    public function accept(AcceptInvitationRequest $request, AuthService $auth): JsonResponse
    {
        $user = $this->invitations->accept($request->validated('token'), Arr::except($request->userAttributes(), 'token'));
        $auth->startSession($request, $user);

        return ApiResponse::created(['user' => new UserResource($user)], 'Welcome to MetalIndex! Your account is ready.');
    }

    /** POST /auth/invitations/join: a signed-in user joins the organization of the invitation. */
    public function join(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:255']])['token'];
        $member = $this->invitations->join($token, $request->user());

        return ApiResponse::success(['organization_id' => $member->organization_id], "Welcome to {$member->organization->name}!");
    }

    /** @return array<string, mixed> */
    private function present(UserInvitation $invitation): array
    {
        return (new InvitationResource($invitation->load(['role', 'inviter'])))->resolve();
    }
}
