<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\ListGroupsRequest;
use App\Http\Requests\Organization\ListPageRequest;
use App\Http\Requests\Organization\SaveTeamRequest;
use App\Http\Resources\Organization\MemberResource;
use App\Http\Resources\Organization\TeamResource;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Team;
use App\Repositories\OrganizationRepository;
use App\Services\Organizations\TeamService;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/organizations/{organization}/teams */
class TeamController extends Controller
{
    public function __construct(
        private readonly TeamService $teams,
        private readonly OrganizationRepository $repository,
    ) {}

    public function index(ListGroupsRequest $request, Organization $organization): JsonResponse
    {
        return ApiResponse::paginated(
            $this->repository->teams(OrganizationAccess::current($request), $request->filters())->paginate($request->perPage())->withQueryString(),
            TeamResource::class,
            'Teams retrieved successfully',
        );
    }

    public function store(SaveTeamRequest $request, Organization $organization): JsonResponse
    {
        $team = $this->teams->create($request->user(), $organization, $request->validated());

        return ApiResponse::created($this->present($team), "The team {$team->name} was created.");
    }

    public function show(Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::success($this->present($team), 'Team retrieved successfully');
    }

    public function update(SaveTeamRequest $request, Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::success($this->present($this->teams->update($request->user(), $team, $request->validated())), 'The team was saved.');
    }

    public function archive(Request $request, Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::success($this->present($this->teams->archive($request->user(), $team)), 'The team is archived.');
    }

    public function restore(Request $request, Organization $organization, Team $team): JsonResponse
    {
        $leader = $request->validate(['leader_member_id' => ['sometimes', 'nullable', 'integer', 'min:1']])['leader_member_id'] ?? null;
        $team = $this->teams->restore($request->user(), $team, $leader === null ? null : (int) $leader);

        return ApiResponse::success($this->present($team), 'The team is active again.');
    }

    public function members(ListPageRequest $request, Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::paginated(
            $this->repository->teamMembers($team)->paginate($request->perPage())->withQueryString(),
            MemberResource::class,
            'Team members retrieved successfully',
        );
    }

    public function addMember(Request $request, Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::created($this->present($this->teams->addMember($request->user(), $team, $this->memberId($request))), 'The member was added.');
    }

    public function removeMember(Request $request, Organization $organization, Team $team, OrganizationMember $member): JsonResponse
    {
        return ApiResponse::success($this->present($this->teams->removeMember($request->user(), $team, $member)), 'The member left the team.');
    }

    public function changeLeader(Request $request, Organization $organization, Team $team): JsonResponse
    {
        return ApiResponse::success($this->present($this->teams->changeLeader($request->user(), $team, $this->memberId($request))), 'The team has a new leader.');
    }

    private function memberId(Request $request): int
    {
        return (int) $request->validate(['member_id' => ['required', 'integer', 'min:1']])['member_id'];
    }

    /** @return array{team: array<string, mixed>} */
    private function present(Team $team): array
    {
        return ['team' => (new TeamResource($this->repository->team($team)))->resolve()];
    }
}
