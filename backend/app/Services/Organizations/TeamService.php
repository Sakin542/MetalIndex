<?php

namespace App\Services\Organizations;

use App\Enums\ActiveStatus;
use App\Enums\TeamRole;
use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Team;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Organizations\OrganizationAccess;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Research teams. An active team always has exactly one leader. */
class TeamService
{
    private const FIELDS = ['name', 'description', 'research_focus'];

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array{name: string, description?: string|null, research_focus?: string|null, department_id?: int|null, leader_member_id: int}  $data */
    public function create(User $actor, Organization $organization, array $data): Team
    {
        return OrganizationTransaction::authorized('createTeams', $actor, $organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($data) {
            $departmentId = $data['department_id'] ?? null;
            $access->checkTeamsOf($departmentId)->authorize();
            OrganizationTransaction::activeDepartmentId($organization, $departmentId);
            $leader = OrganizationTransaction::activeMember($organization, $data['leader_member_id'], 'leader_member_id');

            $team = new Team(Arr::only($data, self::FIELDS));
            $team->forceFill(['organization_id' => $organization->getKey(), 'department_id' => $departmentId])->save();
            $team->setRelation('organization', $organization);
            $team->members()->attach($leader->getKey(), ['role' => TeamRole::Leader->value]);

            $this->log($actor, $team, 'team_created', "Created the team {$team->name}", null, [
                ...$team->only(self::FIELDS),
                'department' => $this->departmentName($team), 'leader' => $leader->user->name,
            ]);

            return $team;
        });
    }

    /** @param  array{name: string, description?: string|null, research_focus?: string|null, department_id?: int|null}  $data */
    public function update(User $actor, Team $team, array $data): Team
    {
        return $this->change('update', $actor, $team, function (Team $team, User $actor, OrganizationAccess $access) use ($data) {
            $this->ensureActive($team);
            $old = [...$team->only(self::FIELDS), 'department' => $this->departmentName($team)];

            if (array_key_exists('department_id', $data) && $data['department_id'] !== $team->department_id) {
                // Moving needs the right to manage teams on both sides; leading the team is not enough.
                $access->checkTeamsOf($team->department_id)->authorize();
                $access->checkTeamsOf($data['department_id'])->authorize();
                $team->department_id = OrganizationTransaction::activeDepartmentId($team->organization, $data['department_id']);
            }

            $team->fill(Arr::only($data, self::FIELDS))->save();
            $team->unsetRelation('department');
            $new = [...$team->only(self::FIELDS), 'department' => $this->departmentName($team)];
            $changed = array_filter(array_keys($new), fn ($key) => $new[$key] !== $old[$key]);

            if ($changed !== []) {
                $keys = array_flip($changed);
                $this->log($actor, $team, 'team_updated', "Edited the team {$team->name}", array_intersect_key($old, $keys), array_intersect_key($new, $keys));
            }
        });
    }

    public function archive(User $actor, Team $team): Team
    {
        return $this->change('archive', $actor, $team, function (Team $team, User $actor) {
            $this->ensureActive($team);
            $this->setStatus($actor, $team, ActiveStatus::Archived, 'team_archived', 'Archived');
        });
    }

    public function restore(User $actor, Team $team, ?int $leaderId): Team
    {
        return $this->change('archive', $actor, $team, function (Team $team, User $actor) use ($leaderId) {
            if ($team->isActive()) {
                throw ApiException::conflict('This team is active already.');
            }
            if ($team->department_id !== null && ! $team->department()->where('status', ActiveStatus::Active)->exists()) {
                throw ApiException::conflict('The department of this team is archived. Restore the department first.');
            }

            if ($leaderId !== null) {
                $this->setLeader($actor, $team, OrganizationTransaction::activeMember($team->organization, $leaderId, 'leader_member_id'));
            } elseif (! $team->leaders()->active()->exists()) {
                throw ValidationException::withMessages(['leader_member_id' => ['The leader is gone. Choose a new leader for this team.']]);
            }

            $this->setStatus($actor, $team, ActiveStatus::Active, 'team_restored', 'Restored');
        });
    }

    public function addMember(User $actor, Team $team, int $memberId): Team
    {
        return $this->change('update', $actor, $team, function (Team $team, User $actor) use ($memberId) {
            $this->ensureActive($team);
            $member = OrganizationTransaction::activeMember($team->organization, $memberId, 'member_id');

            if ($team->members()->whereKey($member->getKey())->exists()) {
                throw ValidationException::withMessages(['member_id' => ["{$member->user->name} is in this team already."]]);
            }

            $team->members()->attach($member->getKey(), ['role' => TeamRole::Member->value]);
            $this->log($actor, $team, 'team_member_added', "Added {$member->user->name} to the team {$team->name}", null, ['member' => $member->user->name]);
        });
    }

    public function removeMember(User $actor, Team $team, OrganizationMember $member): Team
    {
        return $this->change('removeMember', $actor, $team, function (Team $team, User $actor) use ($member) {
            $this->ensureActive($team);
            $member = $team->members()->with('user')->findOrFail($member->getKey());

            if ($member->pivot->role === TeamRole::Leader->value) {
                throw ApiException::conflict("{$member->user->name} leads this team. Choose a new leader first.");
            }

            $team->members()->detach($member->getKey());
            $this->log($actor, $team, 'team_member_removed', "Removed {$member->user->name} from the team {$team->name}", ['member' => $member->user->name], null);
        }, [$member]);
    }

    /** The new leader joins the team if needed; the previous one stays in it as a member. */
    public function changeLeader(User $actor, Team $team, int $memberId): Team
    {
        return $this->change('update', $actor, $team, function (Team $team, User $actor) use ($memberId) {
            $this->ensureActive($team);
            $this->setLeader($actor, $team, OrganizationTransaction::activeMember($team->organization, $memberId, 'member_id'));
        });
    }

    private function setLeader(User $actor, Team $team, OrganizationMember $new): void
    {
        $old = $team->leaders()->with('user')->get();

        if ($old->contains($new)) {
            return;
        }

        foreach ($old as $leader) {
            $team->members()->updateExistingPivot($leader->getKey(), ['role' => TeamRole::Member->value]);
        }
        $team->members()->syncWithoutDetaching([$new->getKey() => ['role' => TeamRole::Leader->value]]);
        $team->unsetRelation('leaders');

        $this->log(
            $actor, $team, 'team_leader_changed', "{$new->user->name} now leads the team {$team->name}",
            ['leader' => $old->first()?->user->name], ['leader' => $new->user->name],
        );
    }

    /**
     * @param  Closure(Team, User, OrganizationAccess): void  $callback
     * @param  list<mixed>  $arguments  More arguments for the policy.
     */
    private function change(string $ability, User $actor, Team $team, Closure $callback, array $arguments = []): Team
    {
        return OrganizationTransaction::run($actor, $team->loadMissing('organization')->organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($ability, $team, $callback, $arguments) {
            $team = $organization->teams()->lockForUpdate()->findOrFail($team->getKey());
            $team->setRelation('organization', $organization);
            Gate::forUser($actor)->authorize($ability, [$team, ...$arguments]);
            $callback($team, $actor, $access);
            // The policy looked at the leader before the change.
            $team->unsetRelation('leaders');

            return $team;
        });
    }

    private function setStatus(User $actor, Team $team, ActiveStatus $status, string $action, string $verb): void
    {
        $old = $team->status;
        $team->forceFill(['status' => $status])->save();
        $this->log($actor, $team, $action, "{$verb} the team {$team->name}", ['status' => $old->value], ['status' => $status->value]);
    }

    private function ensureActive(Team $team): void
    {
        if (! $team->isActive()) {
            throw ApiException::conflict('This team is archived. Restore it first.');
        }
    }

    private function departmentName(Team $team): ?string
    {
        return $team->department_id === null ? null : $team->department()->value('name');
    }

    private function log(User $actor, Team $team, string $action, string $description, ?array $old, ?array $new): void
    {
        $this->activity->log('organizations', $action, $description, $team, $old, $new, actor: $actor, organization: $team->organization);
    }
}
