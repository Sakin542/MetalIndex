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
        $organization = $this->invitation->organization?->name;
        $place = $organization ?? 'MetalIndex';
        $role = $this->invitation->organization_role?->label() ?? $this->invitation->role->name;
        $inviter = $this->invitation->inviter->name;
        $days = (int) round($this->invitation->last_sent_at->diffInDays($this->invitation->expires_at));

        return BrandedEmail::make([
            'subject' => $organization === null ? 'You are invited to MetalIndex' : "Join {$organization} on MetalIndex",
            'preheader' => "{$inviter} invited you to join {$place} as {$role}.",
            'greeting' => 'Hello!',
            'title' => "Join {$place}",
            'intro' => $organization === null
                ? "{$inviter} invited you to MetalIndex, the heavy-metal pollution research platform, with the role {$role}. Create your account to get started."
                : "{$inviter} invited you to {$organization} on MetalIndex, the heavy-metal pollution research platform, with the role {$role}. Log in to accept, or create your account if you are new.",
            'button' => ['label' => 'Accept invitation', 'url' => FrontendUrl::to('/accept-invitation').'#token='.$this->token],
            'notice' => 'This link works once and expires in '.($days === 1 ? '1 day' : "{$days} days").'.',
            'footnote' => "Weren't expecting this? You can safely ignore this email.",
        ]);
    }
}
