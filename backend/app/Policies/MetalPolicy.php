<?php

namespace App\Policies;

use App\Enums\MetalState;
use App\Enums\OrganizationPermission;
use App\Models\HeavyMetal;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\Response;

/**
 * Who changes a metal. Outside an organization: the standard metals, by the platform
 * administrator only. Inside one: its own metals; standard ones can only be read there.
 * A metal of another organization never gets here, it is not found.
 */
class MetalPolicy
{
    /** A metal that can be used at once. */
    public function create(User $user): Response
    {
        return $this->inOrganization() ? $this->allows($user, 'metals.create') : $this->standard($user);
    }

    /** A draft that somebody else has to accept. */
    public function propose(User $user): Response
    {
        return $this->inOrganization() ? $this->allows($user, 'metals.propose') : $this->standard($user);
    }

    public function update(User $user, HeavyMetal $metal): Response
    {
        $ownDraft = $metal->state === MetalState::Draft && (int) $metal->created_by === $user->getKey();

        return $this->own($user, $metal) ?? $this->allows($user, $ownDraft ? 'metals.propose' : 'metals.create');
    }

    public function accept(User $user, HeavyMetal $metal): Response
    {
        return $this->own($user, $metal) ?? $this->allows($user, 'metals.create');
    }

    /** A second person looks at it, so neither who wrote it nor who changed it last. */
    public function verify(User $user, HeavyMetal $metal): Response
    {
        if ($metal->isStandard()) {
            return Response::deny('Standard metals have a source for every value and need no confirmation.');
        }
        $allowed = $this->managed();

        return $allowed->allowed() && in_array($user->getKey(), array_map(intval(...), array_filter([$metal->created_by, $metal->updated_by])), true)
            ? Response::deny('You added or changed this metal yourself. Somebody else has to confirm it.', 'same_person') : $allowed;
    }

    public function archive(User $user, HeavyMetal $metal): Response
    {
        return $this->own($user, $metal) ?? $this->managed();
    }

    public function restore(User $user, HeavyMetal $metal): Response
    {
        return $this->archive($user, $metal);
    }

    public function delete(User $user, HeavyMetal $metal): Response
    {
        $ownDraft = $metal->state === MetalState::Draft && (int) $metal->created_by === $user->getKey();

        return $this->own($user, $metal) ?? ($ownDraft ? $this->allows($user, 'metals.propose') : $this->managed());
    }

    /** The answer for a standard metal; NULL for one of the organization. */
    private function own(User $user, HeavyMetal $metal): ?Response
    {
        if (! $metal->isStandard()) {
            return null;
        }

        return $this->inOrganization() ? Response::deny('This is a standard metal that everybody shares. Only a platform administrator changes it.') : $this->standard($user);
    }

    private function standard(User $user): Response
    {
        return $user->hasPermission('metals.manage') ? Response::allow() : Response::deny('Only a platform administrator changes the standard metals.');
    }

    private function allows(User $user, string $permission): Response
    {
        $access = ProjectAccess::ofRequest(request());
        $active = $access->organization->allowUnlessReadOnly();

        return $active->denied() || $access->may($permission) ? $active : Response::deny('Your role does not allow this.');
    }

    private function managed(): Response
    {
        return ProjectAccess::ofRequest(request())->organization->check(OrganizationPermission::ManageSettings);
    }

    private function inOrganization(): bool
    {
        return TenantContext::current()->id() !== null;
    }
}
