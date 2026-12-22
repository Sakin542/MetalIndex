<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Email verification through signed links (see VerifyEmailNotification).
 */
class EmailVerificationService
{
    /**
     * Verifies the address in a signed link. Returns false if it was already verified.
     *
     * The signature covers the path and query (id, hash, expires), so neither
     * the user ID nor the expiry can be altered; the hash ties the link to
     * the email address it was sent to.
     */
    public function verify(Request $request, string $id, string $hash): bool
    {
        if (! URL::hasCorrectSignature($request, absolute: false)) {
            throw ApiException::forbidden('This verification link is invalid. Request a new verification email.');
        }

        if (! URL::signatureHasNotExpired($request)) {
            throw ApiException::forbidden('This verification link has expired. Log in and request a new verification email.');
        }

        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            throw ApiException::forbidden('This verification link is invalid. Request a new verification email.');
        }

        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        return true;
    }

    /**
     * Sends a new verification email. Returns false if the address is already verified.
     */
    public function resend(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('The verification email could not be sent right now. Please try again in a few minutes.', 503);
        }

        return true;
    }
}
