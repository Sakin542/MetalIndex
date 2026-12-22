<?php

namespace App\Notifications\Auth;

use App\Support\BrandedEmail;
use App\Support\FrontendUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Password-reset message ("Field Report" design). The link opens the React
 * page /reset-password, which posts the token to POST /api/v1/auth/reset-password.
 */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return BrandedEmail::make([
            'subject' => 'Reset your MetalIndex password',
            'preheader' => 'Choose a new password for your MetalIndex account.',
            'greeting' => BrandedEmail::hello($notifiable->name ?? null),
            'title' => 'Choose a new password',
            'intro' => 'We received a request to reset the password of your MetalIndex account. Use the button below to choose a new one.',
            'button' => ['label' => 'Choose a new password', 'url' => $this->resetUrl($notifiable)],
            'notice' => "This link works once and expires in {$minutes} minutes. Choosing a new password signs you out on every other device.",
            'footnote' => "Didn't ask for this? Ignore this email: your password stays unchanged.",
        ]);
    }

    protected function resetUrl($notifiable): string
    {
        return FrontendUrl::to('/reset-password', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
