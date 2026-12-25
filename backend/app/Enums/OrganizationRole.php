<?php

namespace App\Enums;

/**
 * Role inside one organization, stored on the membership. It is separate from the
 * platform role (UserRole) and never gives platform rights.
 */
enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case DepartmentHead = 'department_head';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Organization Admin',
            self::DepartmentHead => 'Department Head',
            self::Member => 'Member',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Everything in the organization, including ownership transfer and archiving',
            self::Admin => 'Members, departments, teams and settings. Cannot change or remove an Owner',
            self::DepartmentHead => 'Views the organization and manages the teams of the own department',
            self::Member => 'Views the organization, departments, teams and member names',
        };
    }

    /** 1 is the most powerful. */
    public function rank(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }

    public function isHigherThan(self $other): bool
    {
        return $this->rank() < $other->rank();
    }

    /** @return list<OrganizationPermission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => OrganizationPermission::cases(),
            self::Admin => array_values(array_filter(
                OrganizationPermission::cases(),
                fn (OrganizationPermission $p) => ! in_array($p, [OrganizationPermission::Archive, OrganizationPermission::Transfer], true),
            )),
            // Teams of the own department on top: TeamPolicy.
            self::DepartmentHead, self::Member => [OrganizationPermission::View, OrganizationPermission::ViewMembers],
        };
    }

    public function has(OrganizationPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** @return list<self> Roles that can be given by invitation or role change. Owner has its own, safer way. */
    public static function assignable(): array
    {
        return [self::Admin, self::DepartmentHead, self::Member];
    }
}
