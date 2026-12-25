<?php

namespace App\Notifications\Auth;

use App\Support\BrandedEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Security notice to the previous address. */
class EmailChangedNotification extends Notification
{
    public function __construct(private readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return BrandedEmail::make([
            'subject' => 'Your MetalIndex email address was changed',
            'preheader' => 'This address is no longer used for your MetalIndex account.',
            'greeting' => BrandedEmail::hello($this->name),
            'title' => 'Your email address was changed',
            'intro' => 'Your MetalIndex account now uses a different email address. You can no longer sign in with this one.',
            'footnote' => "Wasn't you? Contact your MetalIndex administrator right away.",
        ]);
    }
}
