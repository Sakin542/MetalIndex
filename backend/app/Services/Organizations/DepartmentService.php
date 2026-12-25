<?php

namespace App\Services\Organizations;

use App\Enums\ActiveStatus;
use App\Enums\OrganizationRole;
use App\Exceptions\ApiException;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Departments and their heads.
 *
 * The role Department Head and being the head of a department always go together:
 * a Member who becomes head gets the role, and loses it with the last department.
 * Owners and Organization Admins can be heads too and keep their higher role.
 */
class DepartmentService
{
    private const FIELDS = ['name', 'code', 'description'];

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array{name: string, code: string, description?: string|null, head_member_id?: int|null}  $data */
    public function create(User $actor, Organization $organization, array $data): Department
    {
        return OrganizationTransaction::authorized('manageDepartments', $actor, $organization, function (Organization $organization, User $actor) use ($data) {
            $this->ensureCodeIsFree($organization, $data['code']);

            $department = new Department(Arr::only($data, self::FIELDS));
            $department->organization()->associate($organization);
            $department->save();
            $this->log($actor, $department, 'department_created', "Created the department {$department->name}", null, $department->only(self::FIELDS));

            if (isset($data['head_member_id'])) {
                $this->setHead($actor, $department, OrganizationTransaction::activeMember($organization, $data['head_member_id'], 'head_member_id'));
            }

            return $department;
        });
    }

    /** @param  array{name: string, code: string, description?: string|null, head_member_id?: int|null}  $data */
    public function update(User $actor, Department $department, array $data): Department
    {
        return $this->change($actor, $department, function (Department $department, User $actor) use ($data) {
            $this->ensureActive($department);
            $this->ensureCodeIsFree($department->organization, $data['code'], $department);

            $department->fill(Arr::only($data, self::FIELDS));
            $changed = array_keys($department->getDirty());

            if ($changed !== []) {
                $old = array_intersect_key($department->getOriginal(), array_flip($changed));
                $department->save();
                $this->log($actor, $department, 'department_updated', "Edited the department {$department->name}", $old, $department->only($changed));
            }

            if (array_key_exists('head_member_id', $data)) {
                $this->setHead($actor, $department, $data['head_member_id'] === null
                    ? null
                    : OrganizationTransaction::activeMember($department->organization, $data['head_member_id'], 'head_member_id'));
            }
        });
    }

    public function archive(User $actor, Department $department): Department
    {
        return $this->change($actor, $department, function (Department $department, User $actor) {
            $this->ensureActive($department);
            $members = $department->currentMembers()->count();
            $teams = $department->activeTeams()->count();

            if ($members + $teams > 0) {
                throw ApiException::conflict(sprintf(
                    '%s still has %d %s and %d active %s. Move them to another department first.',
                    $department->name, $members, $members === 1 ? 'member' : 'members', $teams, $teams === 1 ? 'team' : 'teams',
                ));
            }

            $this->setHead($actor, $department, null);
            $this->setStatus($actor, $department, ActiveStatus::Archived, 'department_archived', 'Archived');
        });
    }

    public function restore(User $actor, Department $department): Department
    {
        return $this->change($actor, $department, function (Department $department, User $actor) {
            if ($department->isActive()) {
                throw ApiException::conflict('This department is active already.');
            }

            $this->setStatus($actor, $department, ActiveStatus::Active, 'department_restored', 'Restored');
        });
    }

    // Used by MembershipService inside its own transaction -----------------------

    /** $head must be an active member of the same organization. */
    public function setHead(User $actor, Department $department, ?OrganizationMember $head): void
    {
        $previous = $department->head_user_id;

        if ($previous === $head?->user_id) {
            return;
        }

        $names = User::withTrashed()->whereKey(array_filter([$previous, $head?->user_id]))->pluck('name', 'id');
        $department->forceFill(['head_user_id' => $head?->user_id])->save();
        $department->unsetRelation('head');
        $this->log(
            $actor, $department, 'department_head_changed', "Changed the head of {$department->name}",
            ['head' => $names[$previous] ?? null], ['head' => $names[$head?->user_id] ?? null],
        );

        if ($previous !== null) {
            $this->dropRoleWithoutDepartment($actor, $department->organization, $previous);
        }

        if ($head !== null) {
            $head->department_id ??= $department->id;
            $head->save();

            if ($head->role === OrganizationRole::Member) {
                $this->giveRole($actor, $head, OrganizationRole::DepartmentHead);
            }
        }
    }

    /** The person can no longer be head of anything, e.g. because they left. */
    public function endHeadships(User $actor, OrganizationMember $member): void
    {
        foreach ($member->organization->departments()->where('head_user_id', $member->user_id)->get() as $department) {
            $department->setRelation('organization', $member->organization);
            $this->setHead($actor, $department, null);
        }

        $member->refresh();
    }

    public function giveRole(User $actor, OrganizationMember $member, OrganizationRole $role): void
    {
        $old = $member->role;
        $member->forceFill(['role' => $role])->save();
        $name = $member->loadMissing('user')->user->name;
        $this->activity->log(
            'organizations', 'member_role_changed', "Changed the role of {$name} from {$old->label()} to {$role->label()}",
            $member->user, ['role' => $old->value], ['role' => $role->value], actor: $actor, organization: $member->organization,
        );
    }

    private function dropRoleWithoutDepartment(User $actor, Organization $organization, int $userId): void
    {
        $member = $organization->members()->with('user')->where('user_id', $userId)->first();

        if ($member?->role === OrganizationRole::DepartmentHead && ! $organization->departments()->where('head_user_id', $userId)->exists()) {
            $this->giveRole($actor, $member->setRelation('organization', $organization), OrganizationRole::Member);
        }
    }

    /** @param  \Closure(Department, User): void  $callback */
    private function change(User $actor, Department $department, \Closure $callback): Department
    {
        return OrganizationTransaction::authorized('manageDepartments', $actor, $department->loadMissing('organization')->organization, function (Organization $organization, User $actor) use ($department, $callback) {
            $department = $organization->departments()->lockForUpdate()->findOrFail($department->getKey());
            $department->setRelation('organization', $organization);
            $callback($department, $actor);

            return $department;
        });
    }

    private function setStatus(User $actor, Department $department, ActiveStatus $status, string $action, string $verb): void
    {
        $old = $department->status;
        $department->forceFill(['status' => $status])->save();
        $this->log($actor, $department, $action, "{$verb} the department {$department->name}", ['status' => $old->value], ['status' => $status->value]);
    }

    private function ensureActive(Department $department): void
    {
        if (! $department->isActive()) {
            throw ApiException::conflict('This department is archived. Restore it first.');
        }
    }

    private function ensureCodeIsFree(Organization $organization, string $code, ?Department $except = null): void
    {
        if ($organization->departments()->where('code', $code)->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))->exists()) {
            throw ValidationException::withMessages(['code' => ['Another department of this organization has this code.']]);
        }
    }

    private function log(User $actor, Department $department, string $action, string $description, ?array $old, ?array $new): void
    {
        $this->activity->log('organizations', $action, $description, $department, $old, $new, actor: $actor, organization: $department->organization);
    }
}
