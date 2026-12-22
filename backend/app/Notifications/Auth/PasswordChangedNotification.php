<?php

namespace App\Notifications\Auth;

use App\Support\BrandedEmail;
use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security notice ("Field Report" design) sent after a password was changed
 * or reset, so the owner notices if someone else did it.
 */
class PasswordChangedNotification extends Notification
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return BrandedEmail::make([
            'subject' => 'Your MetalIndex password was changed',
            'preheader' => 'Security notice: the password of your MetalIndex account was just changed.',
            'greeting' => BrandedEmail::hello($notifiable->name ?? null),
            'title' => 'Your password was changed',
            'intro' => 'The password of your MetalIndex account was changed on '.now()->format('j F Y \a\t H:i T').'. You have been signed out of your other sessions.',
            'notice' => 'If you made this change, no action is needed.',
            'button' => ['label' => "This wasn't me", 'url' => FrontendUrl::to('/forgot-password')],
            'footnote' => "If you didn't change your password, reset it straight away and tell your MetalIndex administrator.",
        ]);
    }
}
