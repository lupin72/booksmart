<?php

namespace App\Identity\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the Instance Admin that the Claude subscription token was rejected
 * and how to renew it.
 */
class SubscriptionTokenRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config()->string('app.name');

        return (new MailMessage)
            ->subject("{$app}: the Claude subscription token was rejected")
            ->line("Claude rejected the subscription token {$app} uses for Enrichment, so new Bookmarks fail at the Enriching step.")
            ->line($this->reason)
            ->line('Run `claude setup-token` on a machine with a browser, put the new token in CLAUDE_CODE_OAUTH_TOKEN, restart the queue workers, then Reprocess the failed Bookmarks.');
    }
}
