<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Builds MetalIndex emails in the approved "Field Report" design
 * (resources/views/emails/branded.blade.php + branded-text.blade.php).
 *
 * The HTML is table-based with inline styles so it renders the same in
 * Gmail, Outlook and Apple Mail.
 */
final class BrandedEmail
{
    /**
     * @param  array{
     *     subject: string,
     *     preheader: string,
     *     greeting: string,
     *     title: string,
     *     intro: string,
     *     button?: array{label: string, url: string},
     *     features?: list<string>,
     *     notice?: string,
     *     footnote: string,
     * }  $content
     */
    public static function make(array $content): MailMessage
    {
        $message = (new MailMessage)
            ->subject($content['subject'])
            ->view(
                ['html' => 'emails.branded', 'text' => 'emails.branded-text'],
                [
                    'appName' => config('app.name'),
                    'preheader' => $content['preheader'],
                    'greeting' => $content['greeting'],
                    'title' => $content['title'],
                    'intro' => $content['intro'],
                    'button' => $content['button'] ?? null,
                    'features' => $content['features'] ?? [],
                    'notice' => $content['notice'] ?? null,
                    'footnote' => $content['footnote'],
                    'frontendUrl' => config('metalindex.frontend_url'),
                ],
            );

        // Keeps actionUrl / actionText available to code and tests that inspect the message.
        if (isset($content['button'])) {
            $message->action($content['button']['label'], $content['button']['url']);
        }

        return $message;
    }

    /** "Hello, Ayesha!" from the account's full name. */
    public static function hello(?string $name): string
    {
        $first = trim((string) strtok(trim((string) $name), ' '));

        return $first === '' ? 'Hello!' : "Hello, {$first}!";
    }
}
