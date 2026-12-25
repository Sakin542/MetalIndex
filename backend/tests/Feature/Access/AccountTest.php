<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\LoginHistory;
use App\Models\User;
use App\Notifications\Auth\EmailChangedNotification;
use App\Notifications\Auth\VerifyNewEmailNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** Profile, photo, email change, login history and devices of the signed-in user. */
class AccountTest extends AccessTestCase
{
    private function profile(array $extra = []): array
    {
        return ['name' => 'Jane Doe', 'organization' => 'Lab', 'country' => 'BD', ...$extra];
    }

    public function test_the_orcid_check_digit_is_verified(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $url = self::API.'/auth/profile';

        $this->putJson($url, $this->profile(['orcid' => 'https://orcid.org/0000-0002-1825-0097', 'research_field' => 'Soil chemistry']))->assertOk()
            ->assertJsonPath('data.user.orcid', '0000-0002-1825-0097')->assertJsonPath('data.user.research_field', 'Soil chemistry');
        $this->putJson($url, $this->profile(['orcid' => '0000-0002-1694-233x']))->assertOk();
        foreach (['0000-0002-1825-0098', '0000000218250097', 'abc'] as $wrong) {
            $this->putJson($url, $this->profile(['orcid' => $wrong]))->assertUnprocessable()->assertJsonValidationErrors('orcid');
        }
        $this->putJson($url, $this->profile(['orcid' => '']))->assertOk();
        $this->assertNull($user->fresh()->orcid);
    }

    public function test_the_profile_form_cannot_change_role_status_or_email(): void
    {
        $user = $this->signIn(UserRole::Viewer);

        $this->putJson(self::API.'/auth/profile', $this->profile(['role' => 'admin', 'status' => 'deactivated', 'email' => 'x@y.org', 'profile_photo_path' => '../.env']))->assertOk();

        $fresh = $user->fresh();
        $this->assertSame([UserRole::Viewer, UserStatus::Active, $user->email, null], [$fresh->primaryRole(), $fresh->status, $fresh->email, $fresh->profile_photo_path]);
    }

    public function test_photos_get_a_random_name_and_replace_the_old_file(): void
    {
        Storage::fake('local');
        $user = $this->signIn(UserRole::Viewer);
        $upload = fn (UploadedFile $file) => $this->post(self::API.'/auth/profile/photo', ['photo' => $file]);

        $upload(UploadedFile::fake()->image('me.png', 50, 50))->assertOk();
        $first = $user->fresh()->profile_photo_path;
        $this->assertMatchesRegularExpression('#^profile-photos/\w{40}\.png$#', $first);
        $this->get(self::API.$user->fresh()->photoUrl())->assertOk()->assertHeader('Content-Type', 'image/png');

        $upload(UploadedFile::fake()->image('me.jpg', 50, 50))->assertOk();
        Storage::disk('local')->assertMissing($first);

        $this->deleteJson(self::API.'/auth/profile/photo')->assertOk()->assertJsonPath('data.user.photo_url', null);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_real_images_up_to_2_mb_are_accepted(): void
    {
        Storage::fake('local');
        $this->signIn(UserRole::Viewer);

        foreach ([
            UploadedFile::fake()->image('big.png', 50, 50)->size(2049),
            UploadedFile::fake()->createWithContent('shell.png', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'),
            UploadedFile::fake()->image('anim.gif', 50, 50),
            UploadedFile::fake()->image('photo.php', 50, 50),
        ] as $file) {
            $this->post(self::API.'/auth/profile/photo', ['photo' => $file])->assertUnprocessable()->assertJsonValidationErrors('photo');
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_photos_of_others_need_permission(): void
    {
        Storage::fake('local');
        $other = $this->user();
        Storage::disk('local')->put('profile-photos/a.png', 'x');
        $other->forceFill(['profile_photo_path' => 'profile-photos/a.png'])->save();
        $url = self::API."/users/{$other->id}/photo";

        $this->signIn(UserRole::Researcher);
        $this->getJson($url)->assertForbidden();
        $this->signIn();
        $this->getJson($url)->assertOk();
    }

    public function test_a_new_email_address_must_be_confirmed(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $old = $user->email;

        $this->postJson(self::API.'/auth/email', ['email' => 'next@lab.org'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson(self::API.'/auth/email', ['email' => $this->user()->email, 'current_password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::API.'/auth/email', ['email' => 'Next@Lab.org', 'current_password' => self::PASSWORD])->assertOk()
            ->assertJsonPath('data.user.email', $old)->assertJsonPath('data.user.pending_email', 'next@lab.org');

        $url = $this->confirmationUrl();
        $this->getJson(str_replace('signature=', 'signature=0', $url))->assertForbidden();
        $this->getJson($url)->assertOk();

        $this->assertSame(['next@lab.org', null], [$user->fresh()->email, $user->fresh()->pending_email]);
        $this->getJson($url)->assertForbidden(); // works once
        Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === $old);
        $this->assertSame($old, $this->lastLog('email_changed')->old_values['email']);
    }

    public function test_a_cancelled_or_taken_email_change_is_refused(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $ask = fn () => $this->postJson(self::API.'/auth/email', ['email' => 'next@lab.org', 'current_password' => self::PASSWORD])->assertOk();

        $ask();
        $url = $this->confirmationUrl();
        $this->deleteJson(self::API.'/auth/email')->assertOk();
        $this->getJson($url)->assertForbidden();

        $ask();
        $this->user(attributes: ['email' => 'next@lab.org']);
        $this->getJson($url)->assertConflict();
        $this->assertNotSame('next@lab.org', $user->fresh()->email);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('waysToRecoverAnAccount')]
    public function test_recovering_an_account_stops_a_waiting_email_change(string $how): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $old = $user->email;
        $this->postJson(self::API.'/auth/email', ['email' => 'attacker@evil.test', 'current_password' => self::PASSWORD])->assertOk();
        $url = $this->confirmationUrl();
        $new = ['password' => 'V3ry-Str0ng-Pass!', 'password_confirmation' => 'V3ry-Str0ng-Pass!'];

        if ($how === 'password change') {
            $this->putJson(self::API.'/auth/change-password', ['current_password' => self::PASSWORD, ...$new])->assertOk();
        } elseif ($how === 'password reset') {
            $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
            $this->postJson(self::API.'/auth/reset-password', ['email' => $old, 'token' => $token, ...$new])->assertOk();
        } else {
            $this->signIn();
            $this->sessionFor($user);
            $this->postJson(self::API."/users/{$user->id}/{$how}", ['reason' => 'Stolen password'])->assertOk();
        }

        $this->getJson($url)->assertForbidden();
        $this->assertSame([$old, null], [$user->fresh()->email, $user->fresh()->pending_email]);
    }

    public static function waysToRecoverAnAccount(): array
    {
        return array_map(fn (string $how) => [$how], ['password change', 'password reset', 'force-logout', 'suspend']);
    }

    private function confirmationUrl(): string
    {
        $mail = Notification::sent(new AnonymousNotifiable, VerifyNewEmailNotification::class)->last()->toMail(new AnonymousNotifiable);
        preg_match('#https?://[^"]*verify-email\?[^"]*#', json_encode($mail->viewData, JSON_UNESCAPED_SLASHES), $match);
        parse_str((string) parse_url($match[0], PHP_URL_QUERY), $q);

        return self::API."/auth/email/change/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}";
    }

    public function test_logins_are_recorded_and_everyone_sees_only_their_own(): void
    {
        $user = $this->user();
        $this->user()->loginHistory()->create(['email' => 'other@lab.org', 'successful' => true]);
        $login = fn (string $password) => $this->fromSpa()->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0')
            ->postJson(self::API.'/auth/login', ['email' => $user->email, 'password' => $password]);
        $login('wrong');
        $login(self::PASSWORD)->assertOk();

        $this->getJson(self::API.'/auth/login-history?user_id=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.successful', true)->assertJsonPath('data.0.device', 'Firefox on Windows')
            ->assertJsonPath('data.1.failure_reason', 'invalid_credentials');
        $this->assertStringNotContainsString('wrong', LoginHistory::query()->get()->toJson());
    }

    public function test_login_history_is_pruned_after_twelve_months(): void
    {
        foreach ([13, 11] as $months) {
            $this->travelTo(now()->subMonths($months), fn () => LoginHistory::query()->create(['email' => "m{$months}@lab.org", 'successful' => true]));
        }

        $this->artisan('model:prune', ['--model' => [LoginHistory::class]])->assertSuccessful();

        $this->assertSame(['m11@lab.org'], LoginHistory::query()->pluck('email')->all());
    }

    public function test_devices_are_listed_without_session_ids_and_can_be_signed_out(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $secret = $this->sessionFor($user);
        $this->sessionFor($user);
        $foreign = $this->sessionFor($this->user());

        $response = $this->getJson(self::API.'/auth/devices')->assertOk()->assertDontSee($secret)->assertJsonPath('data.0.device', 'Chrome on Windows');
        $mine = collect($response->json('data'));
        $this->assertCount(2, $mine->where('is_current', false));

        $this->deleteJson(self::API.'/auth/devices/'.hash_hmac('sha256', $foreign, config('app.key')))->assertNotFound();
        $this->deleteJson(self::API.'/auth/devices/'.hash_hmac('sha256', $secret, config('app.key')))->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => $secret]);

        $this->deleteJson(self::API.'/auth/devices')->assertOk();
        $this->assertSame([$foreign], DB::table('sessions')->whereNotNull('user_id')->where('user_id', '!=', $user->id)->pluck('id')->all());
    }

    public function test_changing_the_password_drops_remember_me_cookies_of_other_devices(): void
    {
        $user = $this->signIn(UserRole::Viewer);
        $user->forceFill(['remember_token' => 'stolen'])->save();

        $this->putJson(self::API.'/auth/change-password', [
            'current_password' => self::PASSWORD, 'password' => 'N3w-Str0ng-Passw0rd!', 'password_confirmation' => 'N3w-Str0ng-Passw0rd!',
        ])->assertOk();

        $this->assertNotSame('stolen', $user->fresh()->remember_token);
        $this->lastLog('password_changed');
    }

    public function test_verifying_the_email_activates_a_registration(): void
    {
        $user = User::factory()->unverified()->create(['status' => UserStatus::Pending]);
        $user->markEmailAsVerified();
        $this->assertSame(UserStatus::Active, $user->fresh()->status);

        // Never a way around a block.
        $blocked = User::factory()->unverified()->suspended()->create();
        $blocked->markEmailAsVerified();
        $this->assertSame(UserStatus::Suspended, $blocked->fresh()->status);
    }
}
