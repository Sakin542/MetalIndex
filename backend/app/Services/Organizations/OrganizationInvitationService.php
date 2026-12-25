<?php

namespace App\Services\Organizations;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Access\ActivityLogger;
use App\Services\Access\InvitationService;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Invitations to an organization. Links, tokens and accepting are those of
 * App\Services\Access\InvitationService; this class adds the organization's rules.
 */
class OrganizationInvitationService
{
    public function __construct(
        private readonly InvitationService $invitations,
        private readonly OrganizationSettingsService $settings,
        private readonly MembershipService $members,
        private readonly ActivityLogger $activity,
    ) {}

    /** @return array{invitation: UserInvitation, email_sent: bool} */
    public function invite(User $actor, Organization $organization, string $email, ?OrganizationRole $role, ?int $departmentId): array
    {
        [$invitation, $token] = OrganizationTransaction::authorized('inviteMembers', $actor, $organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($email, $role, $departmentId) {
            $settings = $this->settings->all($organization);
            $role ??= OrganizationRole::from($settings['default_member_role']);

            $this->ensureMayGive($access, $role);
            $this->ensureDomainIsAllowed($email, $settings['allowed_email_domains']);
            $this->ensureNoMember($organization, $email);
            OrganizationTransaction::activeDepartmentId($organization, $departmentId);
            $this->ensureDepartmentNeedsHead($organization, $role, $departmentId);

            return $this->withinHourlyLimit($organization, fn () => $this->issue($actor, $organization, $email, $role, $departmentId, $settings['invitation_expiry_days']));
        });

        return ['invitation' => $invitation, 'email_sent' => $this->invitations->send($invitation, $token)];
    }

    public function resend(User $actor, UserInvitation $invitation): bool
    {
        [$invitation, $token] = OrganizationTransaction::authorized('inviteMembers', $actor, $invitation->loadMissing('organization')->organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($invitation) {
            $invitation = $this->invitations->lockOpen($invitation);
            $settings = $this->settings->all($organization);
            $this->ensureMayGive($access, $invitation->organization_role);
            $this->ensureDomainIsAllowed($invitation->email, $settings['allowed_email_domains']);
            $this->ensureNoMember($organization, $invitation->email);

            return $this->withinHourlyLimit($organization, function () use ($actor, $organization, $invitation, $settings) {
                $token = $this->invitations->renew($actor, $invitation, $this->expiry($settings['invitation_expiry_days']));
                $this->activity->log(
                    'organizations', 'invitation_resent', "Resent the invitation for {$invitation->email}", $invitation, actor: $actor, organization: $organization,
                );

                return [$invitation, $token];
            });
        });

        return $this->invitations->send($invitation, $token);
    }

    public function cancel(User $actor, UserInvitation $invitation): UserInvitation
    {
        return OrganizationTransaction::authorized('inviteMembers', $actor, $invitation->loadMissing('organization')->organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($invitation) {
            $invitation = $this->invitations->lockOpen($invitation);
            $this->ensureMayGive($access, $invitation->organization_role);
            $this->close($actor, $organization, $invitation);

            return $invitation;
        });
    }

    /**
     * Platform Admin: the first Owner of an organization that has none. A member
     * becomes Owner at once; anybody else has to accept an invitation first.
     *
     * @return array{invitation: UserInvitation|null, email_sent: bool}
     */
    public function assignFirstOwner(User $actor, Organization $organization, string $email): array
    {
        $issued = OrganizationTransaction::authorized('assignOwner', $actor, $organization, function (Organization $organization, User $actor) use ($email) {
            if (! $organization->isActive()) {
                throw ApiException::conflict('Restore the organization before you assign an Owner.');
            }
            if ($organization->activeOwners()->exists()) {
                throw ApiException::conflict('This organization has an Owner. Only that Owner can appoint others or transfer the ownership.');
            }

            // One candidate at a time; a new choice replaces the earlier one.
            $organization->invitations()->withStatus('pending')
                ->where(fn ($q) => $q->where('organization_role', OrganizationRole::Owner)->orWhere('email', $email))
                ->lockForUpdate()->get()->each(fn (UserInvitation $open) => $this->close($actor, $organization, $open));

            if ($this->members->promoteToFirstOwner($actor, $organization, $email)) {
                return null;
            }

            $this->ensureNoMember($organization, $email);

            return $this->issue($actor, $organization, $email, OrganizationRole::Owner, null, config('metalindex.auth.invitation_expire_days'));
        });

        return $issued === null
            ? ['invitation' => null, 'email_sent' => false]
            : ['invitation' => $issued[0], 'email_sent' => $this->invitations->send(...$issued)];
    }

    /** @return array{UserInvitation, string} */
    private function issue(User $actor, Organization $organization, string $email, OrganizationRole $role, ?int $departmentId, int $days): array
    {
        [$invitation, $token] = $this->invitations->issue($actor, $email, $this->expiry($days), [
            'organization_id' => $organization->getKey(),
            'open_scope' => $organization->getKey(),
            'organization_role' => $role,
            'department_id' => $departmentId,
        ]);
        $this->activity->log(
            'organizations', 'invitation_sent', "Invited {$email} as {$role->label()}",
            $invitation, null, ['email' => $email, 'role' => $role->value], actor: $actor, organization: $organization,
        );

        return [$invitation, $token];
    }

    private function close(User $actor, Organization $organization, UserInvitation $invitation): void
    {
        $this->invitations->close($invitation);
        $this->activity->log(
            'organizations', 'invitation_cancelled', "Cancelled the invitation for {$invitation->email}", $invitation, actor: $actor, organization: $organization,
        );
    }

    /**
     * Counts only invitations that were really made, for the organization as a whole.
     *
     * @template T
     *
     * @param  \Closure(): T  $send
     * @return T
     */
    private function withinHourlyLimit(Organization $organization, \Closure $send): mixed
    {
        $key = 'organization-invitations|'.$organization->getKey();

        if (RateLimiter::tooManyAttempts($key, config('metalindex.organizations.invitations_per_hour'))) {
            throw ApiException::tooManyRequests(
                'This organization has sent too many invitations in the last hour. Please try again later.', RateLimiter::availableIn($key),
            );
        }

        $result = $send();
        RateLimiter::hit($key, 3600);

        return $result;
    }

    private function ensureMayGive(OrganizationAccess $access, OrganizationRole $role): void
    {
        if (! $access->mayGive($role)) {
            throw ApiException::forbidden('You cannot invite someone with a role higher than your own.');
        }
    }

    /** @param  list<string>  $domains */
    private function ensureDomainIsAllowed(string $email, array $domains): void
    {
        if ($domains !== [] && ! in_array(substr(strrchr($email, '@'), 1), $domains, true)) {
            throw ValidationException::withMessages(['email' => ['Your organization only invites addresses of: '.implode(', ', $domains).'.']]);
        }
    }

    private function ensureNoMember(Organization $organization, string $email): void
    {
        $member = $organization->currentMembers()->whereRelation('user', 'email', $email)->first();

        if ($member !== null) {
            throw ValidationException::withMessages(['email' => [$member->status === MembershipStatus::Suspended
                ? 'This person is a suspended member. Reactivate the membership instead.'
                : 'This person is a member already.']]);
        }
    }

    private function ensureDepartmentNeedsHead(Organization $organization, OrganizationRole $role, ?int $departmentId): void
    {
        if ($role !== OrganizationRole::DepartmentHead) {
            return;
        }
        if ($departmentId === null) {
            throw ValidationException::withMessages(['department_id' => ['Choose the department this person will head.']]);
        }
        if ($organization->departments()->whereKey($departmentId)->whereNotNull('head_user_id')->exists()) {
            throw ValidationException::withMessages(['department_id' => ['This department has a head already. Invite the person as Member and change the head later.']]);
        }
    }

    private function expiry(int $days): Carbon
    {
        return now()->addDays($days);
    }
}
