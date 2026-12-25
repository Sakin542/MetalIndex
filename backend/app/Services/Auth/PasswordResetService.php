<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Forgotten-password flow through Laravel's password broker
 * (hashed, single-use, expiring tokens in password_reset_tokens).
 */
class PasswordResetService
{
    public const LINK_SENT = 'If an account exists for this email address, a password reset link has been sent to it.';

    public const INVALID_LINK = 'This password reset link is invalid or has expired. Please request a new one.';

    public function __construct(private readonly SessionService $sessions) {}

    /**
     * Sends the reset link after the response has been returned, so neither
     * the message nor the response time reveals whether the account exists.
     */
    public function sendResetLink(string $email): void
    {
        defer(function () use ($email) {
            try {
                Password::broker()->sendResetLink(['email' => $email]);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Sends the link right away and reports problems: for administrators, who
     * already know that the account exists.
     */
    public function sendResetLinkNow(User $user): void
    {
        try {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('The email could not be sent right now. Please try again in a few minutes.', 503);
        }

        if ($status === Password::RESET_THROTTLED) {
            throw ApiException::tooManyRequests('A reset link was sent a moment ago. Please wait a minute before sending another one.', 60);
        }
    }

    /**
     * Validates the token, stores the new password, deletes the token, signs
     * out every session of the user and sends a security notice.
     *
     * @param  array{email: string, token: string, password: string}  $data
     */
    public function reset(array $data): User
    {
        $resetUser = null;

        $status = Password::broker()->reset(
            [
                'email' => $data['email'],
                'token' => $data['token'],
                'password' => $data['password'],
                'password_confirmation' => $data['password'],
            ],
            function (User $user, string $password) use (&$resetUser) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    // Whoever knew the old password may have started an email change.
                    'pending_email' => null,
                ]);

                // The reset link was delivered to this address, which proves ownership.
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }

                $user->save();
                $resetUser = $user;
            },
        );

        // Unknown email and bad/expired token get the same answer (no account enumeration).
        if ($status !== Password::PASSWORD_RESET || $resetUser === null) {
            throw ApiException::unprocessable(self::INVALID_LINK, ['token' => [self::INVALID_LINK]]);
        }

        event(new PasswordReset($resetUser));
        $this->sessions->endOtherSessions($resetUser);

        try {
            $resetUser->notify(new PasswordChangedNotification);
        } catch (Throwable $e) {
            report($e);
        }

        return $resetUser;
    }
}
