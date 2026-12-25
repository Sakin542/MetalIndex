<?php

namespace App\Notifications\Auth;

use App\Models\User;
use App\Support\BrandedEmail;
use App\Support\FrontendUrl;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Sent to the new address when a user changes their email. Opens the same React
 * page as the registration link, marked with change=1.
 */
class VerifyNewEmailNotification extends Notification
{
    public function __construct(private readonly User $user) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('metalindex.auth.verification_expire');

        return BrandedEmail::make([
            'subject' => 'Confirm your new MetalIndex email address',
            'preheader' => 'Confirm this address to use it for your MetalIndex account.',
            'greeting' => BrandedEmail::hello($this->user->name),
            'title' => 'Confirm your new email address',
            'intro' => 'You asked to use this address for your MetalIndex account. Until you confirm it, you keep signing in with your current one.',
            'button' => ['label' => 'Confirm new address', 'url' => $this->link($minutes)],
            'footnote' => "The link works for {$minutes} minutes. Didn't ask for this? You can safely ignore this email.",
        ]);
    }

    private function link(int $minutes): string
    {
        $id = $this->user->getKey();
        $hash = sha1((string) $this->user->pending_email);

        $signed = URL::temporarySignedRoute('api.v1.auth.email.change.confirm', now()->addMinutes($minutes), compact('id', 'hash'), absolute: false);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return FrontendUrl::to('/verify-email', ['change' => 1, 'id' => $id, 'hash' => $hash, ...$query]);
    }
}
