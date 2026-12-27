<?php

namespace App\Services\Organizations;

use App\Enums\ActiveStatus;
use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Enums\TeamRole;
use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Access\ActivityLogger;
use App\Support\Organizations\OrganizationAccess;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Everything that happens to a membership. An active organization always keeps an active Owner. */
class MembershipService
{
    public const LAST_OWNER = 'This is the last active Owner. Transfer the ownership or appoint another Owner first.';

    public function __construct(
        private readonly DepartmentService $departments,
        private readonly ActivityLogger $activity,
    ) {}

    public function changeRole(User $actor, OrganizationMember $member, OrganizationRole $role): OrganizationMember
    {
        return $this->change('update', $actor, $member, function (OrganizationMember $member, User $actor, OrganizationAccess $access) use ($role) {
            if (! $access->mayGive($role)) {
                throw ApiException::forbidden('You cannot give a role higher than your own.');
            }
            if ($member->role === $role) {
                throw ApiException::conflict("{$member->user->name} already has the role {$role->label()}.");
            }
            if ($role === OrganizationRole::Owner) {
                $this->ensureUsable($member, 'role');
            }
            if ($member->role === OrganizationRole::Owner) {
                $this->ensureAnotherOwner($member);
            }

            if ($role === OrganizationRole::DepartmentHead) {
                $this->makeHead($actor, $member);

                return;
            }
            if ($role === OrganizationRole::Member) {
                $this->departments->endHeadships($actor, $member);
            }
            if ($member->role !== $role) {
                $this->departments->giveRole($actor, $member, $role);
            }
        });
    }

    public function moveDepartment(User $actor, OrganizationMember $member, ?int $departmentId): OrganizationMember
    {
        return $this->change('update', $actor, $member, function (OrganizationMember $member, User $actor) use ($departmentId) {
            $old = $member->department_id;
            $new = OrganizationTransaction::activeDepartmentId($member->organization, $departmentId);

            if ($old !== $new) {
                $names = $member->organization->departments()->whereKey(array_filter([$old, $new]))->pluck('name', 'id');
                $member->forceFill(['department_id' => $new])->save();
                $this->log(
                    $actor, $member, 'member_moved', "Changed the main department of {$member->user->name}",
                    ['department' => $names[$old] ?? null], ['department' => $names[$new] ?? null],
                );
            }
        });
    }

    public function suspend(User $actor, OrganizationMember $member): OrganizationMember
    {
        return $this->change('update', $actor, $member, function (OrganizationMember $member, User $actor) {
            if ($member->status === MembershipStatus::Suspended) {
                throw ApiException::conflict('This membership is suspended already.');
            }

            $this->ensureReplaceable($member);
            $this->departments->endHeadships($actor, $member);
            $this->setStatus($actor, $member, MembershipStatus::Suspended, 'member_suspended', "Suspended the membership of {$member->user->name}");
        });
    }

    public function reactivate(User $actor, OrganizationMember $member): OrganizationMember
    {
        return $this->change('update', $actor, $member, function (OrganizationMember $member, User $actor) {
            if ($member->status === MembershipStatus::Active) {
                throw ApiException::conflict('This membership is active already.');
            }

            $this->setStatus($actor, $member, MembershipStatus::Active, 'member_reactivated', "Reactivated the membership of {$member->user->name}");
        });
    }

    public function remove(User $actor, OrganizationMember $member): OrganizationMember
    {
        return $this->change('remove', $actor, $member, function (OrganizationMember $member, User $actor) {
            $this->ensureReplaceable($member);
            $this->end($actor, $member, MembershipStatus::Removed, 'member_removed', "Removed {$member->user->name} from the organization");
        });
    }

    public function leave(User $actor, Organization $organization): void
    {
        OrganizationTransaction::authorized('leave', $actor, $organization, function (Organization $organization, User $actor, OrganizationAccess $access) {
            $this->ensureReplaceable($access->membership);
            $this->end($actor, $access->membership, MembershipStatus::Left, 'member_left', "{$actor->name} left the organization");
        });
    }

    /** The new Owner takes over; an Owner who does this becomes Organization Admin. A platform administrator only names the new one. */
    public function transferOwnership(User $actor, Organization $organization, int $memberId): void
    {
        OrganizationTransaction::authorized('transfer', $actor, $organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($memberId) {
            $target = OrganizationTransaction::activeMember($organization, $memberId, 'member_id');
            $this->ensureUsable($target, 'member_id');

            if ($target->is($access->membership)) {
                throw ValidationException::withMessages(['member_id' => ['Choose another member: you are the Owner already.']]);
            }

            $wasOwner = $access->membership?->role === OrganizationRole::Owner;
            $target->forceFill(['role' => OrganizationRole::Owner])->save();
            $wasOwner && $access->membership->forceFill(['role' => OrganizationRole::Admin])->save();
            $this->activity->log(
                'organizations', 'ownership_transferred', "{$actor->name} transferred the ownership of {$organization->name} to {$target->user->name}",
                $organization, $wasOwner ? ['owner' => $actor->name] : null, ['owner' => $target->user->name], actor: $actor, organization: $organization,
            );
        });
    }

    /** For an organization without an active Owner: true if the person is a member already and is Owner now. */
    public function promoteToFirstOwner(User $actor, Organization $organization, string $email): bool
    {
        $member = $organization->members()->with('user')->active()->whereRelation('user', 'email', $email)->first();

        if ($member === null || ! $member->user->isActive()) {
            return false;
        }

        $this->departments->giveRole($actor, $member->setRelation('organization', $organization), OrganizationRole::Owner);

        return true;
    }

    /**
     * The end of an accepted invitation. The organization is locked by the caller
     * (InvitationService). Someone who was a member before gets the same row back.
     */
    public function join(User $user, UserInvitation $invitation): OrganizationMember
    {
        $organization = $invitation->organization;
        $member = $organization->members()->where('user_id', $user->getKey())->lockForUpdate()->first() ?? new OrganizationMember([
            'organization_id' => $organization->getKey(), 'user_id' => $user->getKey(),
        ]);

        if ($member->exists && $member->status->isCurrent()) {
            throw ApiException::conflict("You are already a member of {$organization->name}.");
        }

        $department = $invitation->department?->isActive() ? $invitation->department->setRelation('organization', $organization) : null;
        $role = $invitation->organization_role;
        $becomesHead = $role === OrganizationRole::DepartmentHead;

        $member->forceFill([
            'role' => $becomesHead ? OrganizationRole::Member : $role,
            'status' => MembershipStatus::Active,
            'department_id' => $department?->id,
            'joined_at' => now(),
            'ended_at' => null,
        ])->save();
        $member->setRelation('organization', $organization)->setRelation('user', $user);

        $this->log($user, $member, 'member_joined', "{$user->name} joined {$organization->name}", null, [
            'role' => $member->role->value, 'department' => $department?->name,
        ]);

        // Someone else may have become head since the invitation was sent; that choice wins.
        if ($becomesHead && $department !== null && $department->head_user_id === null) {
            $this->departments->setHead($user, $department, $member);
        }

        $user->forceFill(['organization_id' => $organization->getKey()])->save();

        return $member;
    }

    private function makeHead(User $actor, OrganizationMember $member): void
    {
        $department = $member->department_id === null ? null : $member->organization->departments()->find($member->department_id);

        if ($department === null) {
            throw ValidationException::withMessages(['role' => ['Give this member a main department first. They become its head.']]);
        }

        if ($member->role !== OrganizationRole::Member) {
            $this->departments->giveRole($actor, $member, OrganizationRole::DepartmentHead);
        }

        $this->departments->setHead($actor, $department->setRelation('organization', $member->organization), $member);
    }

    private function end(User $actor, OrganizationMember $member, MembershipStatus $status, string $action, string $description): void
    {
        $this->departments->endHeadships($actor, $member);
        $teams = $member->teams()->pluck('name')->all();
        $department = $member->department()->value('name');
        $member->teams()->detach();
        // Coming back later does not open the old projects again.
        $projects = Project::query()->withTrashed()->whereHas('members', fn ($q) => $q->whereKey($member->user_id))->get();
        $projects->each(fn (Project $project) => $project->members()->detach($member->user_id));

        $old = ['status' => $member->status->value, 'role' => $member->role->value, 'department' => $department, 'teams' => $teams, 'projects' => $projects->pluck('name')->all()];
        $member->forceFill(['status' => $status, 'ended_at' => now(), 'department_id' => null])->save();
        User::query()->whereKey($member->user_id)->where('organization_id', $member->organization_id)->update(['organization_id' => null]);

        $this->log($actor, $member->loadMissing('user'), $action, $description, $old, ['status' => $status->value]);
    }

    private function setStatus(User $actor, OrganizationMember $member, MembershipStatus $status, string $action, string $description): void
    {
        $old = $member->status;
        $member->forceFill(['status' => $status])->save();
        $this->log($actor, $member, $action, $description, ['status' => $old->value], ['status' => $status->value]);
    }

    /** Before someone loses access: another Owner remains, and nobody leaves a team without a leader. */
    private function ensureReplaceable(OrganizationMember $member): void
    {
        if ($member->isActive() && $member->role === OrganizationRole::Owner) {
            $this->ensureAnotherOwner($member);
        }

        $leads = $member->teams()->wherePivot('role', TeamRole::Leader->value)->where('teams.status', ActiveStatus::Active)->pluck('name');

        if ($leads->isNotEmpty()) {
            throw ApiException::conflict("{$member->loadMissing('user')->user->name} leads: {$leads->implode(', ')}. Choose a new leader first.");
        }
    }

    private function ensureAnotherOwner(OrganizationMember $member): void
    {
        if (! $member->organization->activeOwners()->whereKeyNot($member->getKey())->exists()) {
            throw ApiException::conflict(self::LAST_OWNER);
        }
    }

    /** An Owner must be able to sign in. */
    private function ensureUsable(OrganizationMember $member, string $field): void
    {
        if (! $member->isActive() || ! $member->user->isActive()) {
            throw ValidationException::withMessages([$field => ['This person cannot sign in right now, so they cannot become Owner.']]);
        }
    }

    /** @param  Closure(OrganizationMember, User, OrganizationAccess): void  $callback */
    private function change(string $ability, User $actor, OrganizationMember $member, Closure $callback): OrganizationMember
    {
        return OrganizationTransaction::run($actor, $member->loadMissing('organization')->organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($ability, $member, $callback) {
            $member = $organization->members()->with('user')->lockForUpdate()->findOrFail($member->getKey());
            $member->setRelation('organization', $organization);
            Gate::forUser($actor)->authorize($ability, $member);

            if (! $member->status->isCurrent()) {
                throw ApiException::conflict('This person is not a member any more. Invite them again instead.');
            }

            $callback($member, $actor, $access);

            return $member;
        });
    }

    private function log(User $actor, OrganizationMember $member, string $action, string $description, ?array $old, ?array $new): void
    {
        $this->activity->log('organizations', $action, $description, $member->user, $old, $new, actor: $actor, organization: $member->organization);
    }
}
