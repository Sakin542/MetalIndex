<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\Access\InvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

class InvitationTest extends AccessTestCase
{
    private const EMAIL = 'new.person@lab.org';

    private function invite(string $role = 'researcher', string $email = self::EMAIL): UserInvitation
    {
        $this->postJson(self::API.'/invitations', ['email' => $email, 'role' => $role, 'current_password' => self::PASSWORD])
            ->assertCreated()->assertJsonPath('data.email_sent', true);

        return UserInvitation::query()->latest('id')->first();
    }

    /** The token from the most recent email. */
    private function token(): string
    {
        $mail = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->toMail(new AnonymousNotifiable);
        preg_match('/#token=(\w+)/', json_encode([$mail->viewData, $mail->actionUrl], JSON_UNESCAPED_SLASHES), $match);

        return $match[1] ?? $this->fail('No invitation link in the email.');
    }

    private function accept(string $token, array $extra = [])
    {
        // A different browser: nobody signed in, empty session.
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();

        return $this->fromSpa()->postJson(self::API.'/auth/invitations/accept', [
            'token' => $token, 'name' => 'New Person', 'organization' => 'Lab', 'country' => 'BD',
            'password' => 'V3ry-Str0ng-Pass!', 'password_confirmation' => 'V3ry-Str0ng-Pass!', ...$extra,
        ]);
    }

    public function test_an_invited_person_gets_an_active_account_with_the_role(): void
    {
        $this->signIn();
        $this->invite();
        $token = $this->token();

        $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token])->assertOk()
            ->assertJsonPath('data.email', self::EMAIL)->assertJsonPath('data.role_label', 'Researcher');

        // Email address, role and status come from the invitation, not from the request.
        $this->accept($token, ['email' => 'other@lab.org', 'role' => 'admin', 'status' => 'pending'])
            ->assertCreated()->assertJsonPath('data.user.email', self::EMAIL);

        $user = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame([UserRole::Researcher, UserStatus::Active, true], [$user->primaryRole(), $user->status, $user->hasVerifiedEmail()]);
        $this->getJson(self::API.'/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->lastLog('invitation_accepted');
    }

    public function test_an_invitation_stops_working_when_its_sender_loses_the_right_to_invite(): void
    {
        $sender = $this->signIn();
        $invitation = $this->invite('admin');
        $token = $this->token();
        $lookup = fn (string $token) => $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token]);

        $sender->setRole(UserRole::Viewer);
        $lookup($token)->assertStatus(410);
        $sender->setRole(UserRole::Admin);
        $sender->forceFill(['status' => UserStatus::Deactivated])->save();
        $lookup($token)->assertStatus(410);
        $this->accept($token)->assertStatus(410);
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);

        // Another administrator takes responsibility by resending it.
        $this->signIn();
        $this->postJson(self::API."/invitations/{$invitation->id}/resend")->assertOk();
        $this->accept($this->token())->assertCreated();
    }

    public function test_only_a_hash_of_the_token_is_stored_and_nothing_is_logged(): void
    {
        $this->signIn();
        $invitation = $this->invite();
        $token = $this->token();

        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertStringNotContainsString($token, UserInvitation::query()->get()->makeVisible('token_hash')->toJson());
        $log = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString($token, $log);
        $this->assertStringNotContainsString($invitation->token_hash, $log);
        $this->getJson(self::API.'/invitations')->assertOk()->assertDontSee($invitation->token_hash);
    }

    public function test_a_link_works_once(): void
    {
        $this->signIn();
        $this->invite();
        $token = $this->token();

        $this->accept($token)->assertCreated();
        $this->accept($token)->assertGone();
        $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
    }

    public function test_a_link_expires_after_seven_days(): void
    {
        $this->signIn();
        $invitation = $this->invite();
        $token = $this->token();

        $this->travel(7 * 24 * 60 - 1)->minutes();
        $this->postJson(self::API.'/auth/invitations/lookup', ['token' => $token])->assertOk();
        $this->travel(2)->minutes();
        $this->accept($token)->assertGone();
        $this->assertSame('expired', $invitation->fresh()->status());
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_a_cancelled_link_does_not_work(): void
    {
        $this->signIn();
        $invitation = $this->invite();
        $token = $this->token();

        $this->postJson(self::API."/invitations/{$invitation->id}/cancel")->assertOk()->assertJsonPath('data.invitation.status', 'cancelled');
        $this->postJson(self::API."/invitations/{$invitation->id}/cancel")->assertConflict();
        $this->postJson(self::API."/invitations/{$invitation->id}/resend")->assertConflict();
        $this->accept($token)->assertGone();
        $this->lastLog('invitation_cancelled');
    }

    public function test_resending_replaces_the_link_and_the_expiry_date(): void
    {
        $this->signIn();
        $invitation = $this->invite();
        $old = $this->token();
        $this->travel(8)->days(); // also works for an expired one

        $this->postJson(self::API."/invitations/{$invitation->id}/resend")->assertOk()->assertJsonPath('data.invitation.status', 'pending');
        $new = $this->token();

        $this->assertNotSame($old, $new);
        $this->accept($old)->assertGone();
        $this->accept($new)->assertCreated();
    }

    public function test_one_open_invitation_per_email_and_none_for_existing_users(): void
    {
        $this->signIn();
        $existing = $this->user();
        $first = $this->invite();

        $post = fn (string $email) => $this->postJson(self::API.'/invitations', ['email' => $email, 'role' => 'viewer']);
        $post('New.Person@LAB.org')->assertUnprocessable()->assertJsonValidationErrors('email');
        $post(strtoupper($existing->email))->assertUnprocessable()->assertJsonValidationErrors('email');

        // After it expired, a new invitation may take its place; the old one stays closed.
        $this->travel(8)->days();
        $post(self::EMAIL)->assertCreated();
        $this->postJson(self::API."/invitations/{$first->id}/resend")->assertConflict();
    }

    public function test_an_invitation_cannot_be_used_after_the_person_registered(): void
    {
        $this->signIn();
        $invitation = $this->invite();
        $token = $this->token();
        $this->user(attributes: ['email' => self::EMAIL]);

        $this->postJson(self::API."/invitations/{$invitation->id}/resend")->assertUnprocessable();
        $this->accept($token)->assertConflict();
    }

    public function test_inviting_an_administrator_needs_the_password(): void
    {
        $this->signIn();

        $this->postJson(self::API.'/invitations', ['email' => self::EMAIL, 'role' => 'admin'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertSame(UserRole::Admin->value, $this->invite('admin')->role->slug);
    }

    public function test_invitations_are_rate_limited(): void
    {
        $this->signIn();

        for ($i = 0; $i < 10; $i++) {
            $this->invite('viewer', "p{$i}@lab.org");
        }
        $this->postJson(self::API.'/invitations', ['email' => 'p11@lab.org', 'role' => 'viewer'])->assertTooManyRequests();
    }

    public function test_guessing_tokens_is_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->fromSpa()->postJson(self::API.'/auth/invitations/lookup', ['token' => str_repeat('a', 64)])->assertGone();
        }
        $this->postJson(self::API.'/auth/invitations/lookup', ['token' => str_repeat('a', 64)])->assertTooManyRequests();
    }
}
