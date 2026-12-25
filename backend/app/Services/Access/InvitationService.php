<?php

namespace App\Services\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\Access\InvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @return array{invitation: UserInvitation, email_sent: bool} */
    public function invite(User $actor, string $email, UserRole $role): array
    {
        $this->ensureMayInviteAs($actor, $role);

        [$invitation, $token] = DB::transaction(function () use ($actor, $email, $role) {
            $this->ensureNoAccount($email);

            $open = UserInvitation::query()->where('open_email', $email)->lockForUpdate()->first();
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
                'expires_at' => $this->expiry(),
                'last_sent_at' => now(),
            ]);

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
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($actor, $invitation, $token) {
            $invitation = $this->lockOpen($invitation);
            $this->ensureMayInviteAs($actor, UserRole::from($invitation->role->slug));
            $this->ensureNoAccount($invitation->email);

            // An expired invitation gave up its place if a newer one exists.
            if ($invitation->open_email === null) {
                throw ApiException::conflict('A newer invitation exists for this email address.');
            }

            $invitation->forceFill([
                'token_hash' => $this->hash($token),
                // Whoever resends it takes responsibility for it (see usable()).
                'invited_by' => $actor->getKey(),
                'expires_at' => $this->expiry(),
                'last_sent_at' => now(),
            ])->save();

            $this->activity->log('invitations', 'invitation_resent', "Resent the invitation for {$invitation->email}", $invitation, actor: $actor);

            return $invitation;
        });

        return $this->send($invitation, $token);
    }

    public function cancel(User $actor, UserInvitation $invitation): UserInvitation
    {
        return DB::transaction(function () use ($actor, $invitation) {
            $invitation = $this->lockOpen($invitation);
            $this->ensureMayInviteAs($actor, UserRole::from($invitation->role->slug));

            $invitation->forceFill(['cancelled_at' => now(), 'open_email' => null])->save();
            $this->activity->log('invitations', 'invitation_cancelled', "Cancelled the invitation for {$invitation->email}", $invitation, actor: $actor);

            return $invitation;
        });
    }

    /** The open invitation behind a link, or an error. */
    public function find(string $token): UserInvitation
    {
        $invitation = UserInvitation::query()->with('role')->where('token_hash', $this->hash($token))->first();

        return $this->usable($invitation);
    }

    /**
     * Creates the account. The link was delivered to the invited address, which
     * proves ownership, so the email address counts as verified.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function accept(string $token, array $attributes): User
    {
        return DB::transaction(function () use ($token, $attributes) {
            $invitation = $this->usable(
                UserInvitation::query()->with('role')->where('token_hash', $this->hash($token))->lockForUpdate()->first(),
            );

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

            $invitation->forceFill([
                'accepted_at' => now(),
                'accepted_user_id' => $user->getKey(),
                'open_email' => null,
            ])->save();

            $this->activity->log(
                'invitations', 'invitation_accepted', "{$user->name} accepted the invitation as {$invitation->role->name}",
                $user, null, ['role' => $invitation->role->slug], actor: $user,
            );

            return $user;
        });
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

        return $sender !== null
            && $sender->isActive()
            && $sender->can('users.invite')
            && ($invitation->role->slug !== UserRole::Admin->value || $sender->isAdmin());
    }

    private function lockOpen(UserInvitation $invitation): UserInvitation
    {
        $invitation = UserInvitation::query()->with('role')->lockForUpdate()->findOrFail($invitation->getKey());

        if (in_array($invitation->status(), ['accepted', 'cancelled'], true)) {
            throw ApiException::conflict("This invitation was already {$invitation->status()}.");
        }

        return $invitation;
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

    private function send(UserInvitation $invitation, string $token): bool
    {
        try {
            Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $token));

            return true;
        } catch (Throwable $e) {
            // The invitation is saved; the administrator is told to resend it.
            report($e);

            return false;
        }
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function expiry(): \Illuminate\Support\Carbon
    {
        return now()->addDays(config('metalindex.auth.invitation_expire_days'));
    }
}
