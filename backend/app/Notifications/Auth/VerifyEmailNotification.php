<?php

namespace App\Notifications\Auth;

use App\Support\BrandedEmail;
use App\Support\FrontendUrl;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Email-verification message ("Field Report" design).
 *
 * The link opens the React page /verify-email, which calls
 * GET /api/v1/auth/email/verify/{id}/{hash}?expires=..&signature=..
 * The signature is relative (path + query only), so it stays valid whatever
 * host the frontend uses to reach the API (directly or through the Vite proxy).
 */
class VerifyEmailNotification extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('metalindex.auth.verification_expire');

        return BrandedEmail::make([
            'subject' => 'Verify your MetalIndex email address',
            'preheader' => 'One step left: confirm your email to start using MetalIndex.',
            'greeting' => BrandedEmail::hello($notifiable->name ?? null),
            'title' => 'Confirm your email to start your first field study',
            'intro' => 'Your MetalIndex account is ready. Verify your address and you can record sampling sites, upload laboratory results and calculate pollution indices.',
            'button' => ['label' => 'Verify my email', 'url' => $this->verificationUrl($notifiable)],
            'features' => ['Map sampling sites', 'Upload lab results', 'Calculate HPI, PLI, Igeo'],
            'footnote' => "The link works for {$minutes} minutes. Didn't sign up? You can safely ignore this email.",
        ]);
    }

    protected function verificationUrl($notifiable): string
    {
        $minutes = config('metalindex.auth.verification_expire');

        $signed = URL::temporarySignedRoute(
            'api.v1.auth.verification.verify',
            Carbon::now()->addMinutes($minutes),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
            absolute: false,
        );

        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return FrontendUrl::to('/verify-email', [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
            'expires' => $query['expires'] ?? null,
            'signature' => $query['signature'] ?? null,
        ]);
    }
}
