<?php

namespace App\Services\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\Access\InvitationNotification;
use App\Services\Organizations\MembershipService;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

/**
 * Invitations by email. The link holds a random token; the database holds only
 * its SHA-256 hash. A link works once, expires, and stops working as soon as
 * the invitation is resent or cancelled.
 */
class InvitationService
{
    /** One answer for unknown, used, cancelled and expired links. */
    public const INVALID = 'This invitation link is not valid any more. Ask your administrator to send a new one.';

    public const NOT_SENT = 'The invitation was saved, but the email could not be sent. Please resend it in a few minutes.';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly MembershipService $members,
    ) {}

    /** @return array{invitation: UserInvitation, email_sent: bool} */
    public function invite(User $actor, string $email, UserRole $role): array
    {
        $this->ensureMayInviteAs($actor, $role);

        [$invitation, $token] = DB::transaction(function () use ($actor, $email, $role) {
            $this->ensureNoAccount($email);

            [$invitation, $token] = $this->issue($actor, $email, $this->expiry(), [], $role);

            $this->activity->log(
                'invitations', 'invitation_sent', "Invited {$email} as {$role->label()}",
                $invitation, null, ['email' => $email, 'role' => $role->value], actor: $actor,
            );

            return [$invitation, $token];
        });

        return ['invitation' => $invitation, 'email_sent' => $this->send($invitation, $token)];
    }

    /** New link, new expiry date; the old link stops working. */
    public function resend(User $actor, UserInvitation $invitation): bool
    {
        [$invitation, $token] = DB::transaction(function () use ($actor, $invitation) {
            $invitation = $this->lockOpen($invitation);
            $this->ensureMayInviteAs($actor, UserRole::from($invitation->role->slug));
            $this->ensureNoAccount($invitation->email);
            $token = $this->renew($actor, $invitation, $this->expiry());

            $this->activity->log('invitations', 'invitation_resent', "Resent the invitation for {$invitation->email}", $invitation, actor: $actor);

            return [$invitation, $token];
        });

        return $this->send($invitation, $token);
    }

    public function cancel(User $actor, UserInvitation $invitation): UserInvitation
    {
        return DB::transaction(function () use ($actor, $invitation) {
            $invitation = $this->lockOpen($invitation);
            $this->ensureMayInviteAs($actor, UserRole::from($invitation->role->slug));

            $this->close($invitation);
            $this->activity->log('invitations', 'invitation_cancelled', "Cancelled the invitation for {$invitation->email}", $invitation, actor: $actor);

            return $invitation;
        });
    }

    /** The open invitation behind a link, or an error. */
    public function find(string $token): UserInvitation
    {
        return $this->insideOrganizationOf($token, fn () => $this->usable($this->byToken($token)->first()));
    }

    /** Whether the person must log in to accept instead of creating an account. Only told to the holder of the link. */
    public function hasAccount(UserInvitation $invitation): bool
    {
        return User::query()->where('email', $invitation->email)->exists();
    }

    /**
     * Creates the account. The link was delivered to the invited address, which
     * proves ownership, so the email address counts as verified.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function accept(string $token, array $attributes): User
    {
        return $this->accepting($token, function (UserInvitation $invitation) use ($attributes) {
            if (User::withTrashed()->where('email', $invitation->email)->exists()) {
                throw ApiException::conflict('An account with this email address already exists. Log in instead.');
            }

            $user = new User($attributes);
            $user->forceFill([
                'email' => $invitation->email,
                'email_verified_at' => now(),
                'status' => UserStatus::Active,
            ])->save();
            $user->setRole(UserRole::from($invitation->role->slug));

            $this->markAccepted($invitation, $user);

            if ($invitation->organization !== null) {
                $this->members->join($user, $invitation);
            }

            // A new account concerns the platform, whichever organization it joins.
            TenantContext::current()->platform(fn () => $this->activity->log(
                'invitations', 'invitation_accepted', "{$user->name} accepted the invitation as {$invitation->role->name}",
                $user, null, ['role' => $invitation->role->slug], actor: $user,
            ));

            return $user;
        });
    }

    /** An existing account joins the organization. The signed-in address must be the invited one. */
    public function join(string $token, User $user): OrganizationMember
    {
        return $this->accepting($token, function (UserInvitation $invitation) use ($user) {
            if ($invitation->organization === null) {
                throw ApiException::conflict('You have an account already. This invitation is for new accounts.');
            }
            if (mb_strtolower($user->email) !== $invitation->email) {
                throw ApiException::forbidden('This invitation was sent to another email address. Log in with the account of that address.');
            }

            $this->markAccepted($invitation, $user);

            return $this->members->join($user, $invitation);
        });
    }

    // Building blocks, also used by OrganizationInvitationService. Call them inside a transaction.

    /**
     * Stores an invitation with a new token. One open invitation per address and
     * scope: the platform, or one organization.
     *
     * @param  array<string, mixed>  $attributes  organization_id, open_scope, organization_role, department_id
     * @param  UserRole  $role  Platform role of a new account.
     * @return array{UserInvitation, string}
     */
    public function issue(User $actor, string $email, Carbon $expiresAt, array $attributes = [], UserRole $role = UserRole::Viewer): array
    {
        $open = UserInvitation::query()->where('open_email', $email)->where('open_scope', $attributes['open_scope'] ?? 0)->lockForUpdate()->first();

        if ($open?->status() === 'pending') {
            throw ValidationException::withMessages([
                'email' => ['There is already an open invitation for this email address. Resend or cancel it instead.'],
            ]);
        }
        // Expired: no longer open, so a new invitation may take its place.
        $open?->forceFill(['open_email' => null])->save();

        $token = Str::random(64);
        $invitation = UserInvitation::query()->create([
            'email' => $email,
            'open_email' => $email,
            'role_id' => Role::query()->where('slug', $role->value)->valueOrFail('id'),
            'token_hash' => $this->hash($token),
            'invited_by' => $actor->getKey(),
            'expires_at' => $expiresAt,
            'last_sent_at' => now(),
            ...$attributes,
        ]);

        return [$invitation, $token];
    }

    /** New token and expiry date for a locked, open invitation. */
    public function renew(User $actor, UserInvitation $invitation, Carbon $expiresAt): string
    {
        // An expired invitation gave up its place if a newer one exists.
        if ($invitation->open_email === null) {
            throw ApiException::conflict('A newer invitation exists for this email address.');
        }

        $token = Str::random(64);
        $invitation->forceFill([
            'token_hash' => $this->hash($token),
            // Whoever resends it takes responsibility for it (see usable()).
            'invited_by' => $actor->getKey(),
            'expires_at' => $expiresAt,
            'last_sent_at' => now(),
        ])->save();

        return $token;
    }

    public function close(UserInvitation $invitation): void
    {
        $invitation->forceFill(['cancelled_at' => now(), 'open_email' => null])->save();
    }

    public function lockOpen(UserInvitation $invitation): UserInvitation
    {
        $invitation = UserInvitation::query()->with('role')->lockForUpdate()->findOrFail($invitation->getKey());

        if (in_array($invitation->status(), ['accepted', 'cancelled'], true)) {
            throw ApiException::conflict("This invitation was already {$invitation->status()}.");
        }

        return $invitation;
    }

    /** After the transaction. */
    public function send(UserInvitation $invitation, #[SensitiveParameter] string $token): bool
    {
        try {
            $invitation->load(['role', 'inviter', 'organization']);
            Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $token));

            return true;
        } catch (Throwable $e) {
            // The invitation is saved; the sender is told to resend it.
            report($e);

            return false;
        }
    }

    // -----------------------------------------------------------------------------

    /**
     * Runs an acceptance with everything locked, the organization first: the same
     * order as every other change in an organization, so they cannot block each other.
     *
     * @template T
     *
     * @param  Closure(UserInvitation): T  $callback
     * @return T
     */
    private function accepting(string $token, Closure $callback): mixed
    {
        return $this->insideOrganizationOf($token, fn (?int $organizationId) => DB::transaction(function () use ($token, $organizationId, $callback) {
            if ($organizationId !== null) {
                Organization::query()->lockForUpdate()->find($organizationId);
            }

            return $callback($this->usable($this->byToken($token)->lockForUpdate()->first()));
        }));
    }

    /**
     * Whoever opens a link is not in the organization yet; the link says which one it is.
     *
     * @template T
     *
     * @param  Closure(int|null): T  $callback
     * @return T
     */
    private function insideOrganizationOf(#[SensitiveParameter] string $token, Closure $callback): mixed
    {
        $id = AcrossOrganizations::organizationOfInvitation($this->hash($token));
        $context = TenantContext::current();

        return $id === null ? $context->platform(fn () => $callback(null)) : $context->run($id, fn () => $callback($id));
    }

    /** @return Builder<UserInvitation> */
    private function byToken(string $token): Builder
    {
        return UserInvitation::query()->with(['role', 'inviter', 'organization', 'department'])->where('token_hash', $this->hash($token));
    }

    private function markAccepted(UserInvitation $invitation, User $user): void
    {
        $invitation->forceFill([
            'accepted_at' => now(),
            'accepted_user_id' => $user->getKey(),
            'open_email' => null,
        ])->save();
    }

    private function usable(?UserInvitation $invitation): UserInvitation
    {
        if ($invitation === null || $invitation->status() !== 'pending' || ! $invitation->role->is_active || ! $this->senderMayStillInvite($invitation)) {
            throw new ApiException(self::INVALID, 410);
        }

        return $invitation;
    }

    /** A blocked or demoted sender must not get anyone in through an old link. */
    private function senderMayStillInvite(UserInvitation $invitation): bool
    {
        $sender = $invitation->inviter;

        if ($sender === null || ! $sender->isActive()) {
            return false;
        }

        if ($invitation->organization_id !== null) {
            return $invitation->organization !== null
                && OrganizationAccess::for($sender, $invitation->organization)->mayStillInviteAs($invitation->organization_role);
        }

        return $sender->can('users.invite')
            && ($invitation->role->slug !== UserRole::Admin->value || $sender->isAdmin());
    }

    private function ensureMayInviteAs(User $actor, UserRole $role): void
    {
        if ($role === UserRole::Admin && ! $actor->isAdmin()) {
            throw ApiException::forbidden('Only an administrator can invite an administrator.');
        }
    }

    private function ensureNoAccount(string $email): void
    {
        if (User::withTrashed()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => ['An account with this email address already exists.']]);
        }
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function expiry(): Carbon
    {
        return now()->addDays(config('metalindex.auth.invitation_expire_days'));
    }
}
