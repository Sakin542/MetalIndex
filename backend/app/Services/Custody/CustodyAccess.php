<?php

namespace App\Services\Custody;

use App\Enums\ProjectMemberRole;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\User;
use App\Support\Projects\ProjectAccess;

/**
 * Who may do what with containers. Two groups work with them: the team of the project, and
 * the people of the laboratory that has them. An analyst of a project belongs to the second
 * group only. Closing a project does not stop it, so that custody is never left open.
 */
final class CustodyAccess
{
    private function __construct(public readonly ProjectAccess $access) {}

    public static function for(User $user): self
    {
        return new self(ProjectAccess::for($user));
    }

    public static function of(ProjectAccess $access): self
    {
        return new self($access);
    }

    /** In the team that takes samples: a manager or researcher of the project. */
    public function inTeam(int $projectId): bool
    {
        return $this->access->partOf($projectId) && ($this->access->runsOrganization() || $this->access->roleIn($projectId) !== ProjectMemberRole::Analyst);
    }

    /** In the team of any project. Storage places of the organization hold samples of several. */
    public function inAnyTeam(): bool
    {
        return $this->access->organization->allowUnlessReadOnly()->allowed() && ($this->access->runsOrganization() || ($this->access->organization->membership !== null
            && ProjectMember::query()->where('user_id', $this->access->user->getKey())->whereIn('member_role', [ProjectMemberRole::Manager, ProjectMemberRole::Researcher])->exists()));
    }

    public function inLaboratory(?int $laboratoryId): bool
    {
        return $laboratoryId !== null && $this->access->organization->allowUnlessReadOnly()->allowed() && ($this->access->runsOrganization() || in_array($laboratoryId, $this->access->workLaboratoryIds(), true));
    }

    /** Take, move, store and check a container. */
    public function handles(SampleContainer $c): bool
    {
        // Somebody outside has it, e.g. a carrier: they cannot write anything down, so either side does.
        return $this->access->may('samples.track') && (($c->laboratory_id !== null && $this->inLaboratory($c->laboratory_id))
            || (($c->laboratory_id === null || $c->outside_holder !== null) && $this->inTeam($c->sample->project_id)));
    }

    /** Decide in the project: cancel, explain a problem, approve a disposal, export. */
    public function manages(int $projectId): bool
    {
        return $this->access->may('custody.manage') && $this->access->organization->allowUnlessReadOnly()->allowed() && ($this->access->runsOrganization() || $this->access->leads($projectId));
    }

    /** Custody history as a file. Reading, so also in a read-only organization. */
    public function exports(int $projectId): bool
    {
        return $this->access->may('custody.manage') && ($this->access->runsOrganization() || $this->access->roleIn($projectId) === ProjectMemberRole::Manager);
    }

    /** Make a transfer with containers of this project. */
    public function sends(int $projectId, ?int $fromLaboratory): bool
    {
        return $this->access->may('samples.transfer') && ($fromLaboratory === null ? $this->inTeam($projectId) : $this->inLaboratory($fromLaboratory));
    }

    /** The one it is meant for, or the laboratory it goes to. */
    public function receives(SampleTransfer $transfer): bool
    {
        if ($transfer->type->toLaboratory()) {
            return $this->access->may('samples.review') && $this->inLaboratory($transfer->to_laboratory_id);
        }

        return $transfer->to_user_id === $this->access->user->id && $this->access->may('samples.track') && $this->access->organization->allowUnlessReadOnly()->allowed();
    }

    /** People who do not work with the samples see the history without signatures, contacts and personal notes. */
    public function seesInternal(int $projectId, ?int ...$laboratories): bool
    {
        return $this->access->seesInternal($projectId) || array_intersect(array_filter($laboratories), $this->access->laboratoryIds()) !== [];
    }

    public static function refuse(string $why = 'Your role does not allow this.'): never
    {
        throw ApiException::forbidden($why);
    }

    /** A new transfer to a laboratory starts work, so the project must be running. */
    public function requireRunning(Project $project): void
    {
        $stopped = $this->access->stoppedAs($project->id);
        $stopped === null || throw ApiException::conflict("This project is ".str_replace('_', ' ', $stopped->value).", so nothing new can be sent to a laboratory. Samples that are on their way can still be received, returned, stored and disposed of.");
    }
}
