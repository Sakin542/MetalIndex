<?php

namespace App\Notifications\Access;

use App\Models\UserInvitation;
use App\Support\BrandedEmail;
use App\Support\FrontendUrl;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Invitation email. The token sits in the URL fragment (#token=...), which
 * browsers never send to a server, so it cannot end up in access logs.
 */
class InvitationNotification extends Notification
{
    public function __construct(
        private readonly UserInvitation $invitation,
        #[SensitiveParameter] private readonly string $token,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $role = $this->invitation->role->name;
        $inviter = $this->invitation->inviter->name;
        $days = config('metalindex.auth.invitation_expire_days');

        return BrandedEmail::make([
            'subject' => 'You are invited to MetalIndex',
            'preheader' => "{$inviter} invited you to join MetalIndex as {$role}.",
            'greeting' => 'Hello!',
            'title' => 'Join MetalIndex',
            'intro' => "{$inviter} invited you to MetalIndex, the heavy-metal pollution research platform, with the role {$role}. Create your account to get started.",
            'button' => ['label' => 'Accept invitation', 'url' => FrontendUrl::to('/accept-invitation').'#token='.$this->token],
            'notice' => "This link works once and expires in {$days} days.",
            'footnote' => "Weren't expecting this? You can safely ignore this email.",
        ]);
    }
}
