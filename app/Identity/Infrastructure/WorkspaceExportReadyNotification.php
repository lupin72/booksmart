<?php

namespace App\Identity\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email telling an Owner their Workspace export is ready, with a
 * time-limited download link.
 */
class WorkspaceExportReadyNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly string $downloadUrl,
        public readonly int $validForMinutes,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $validFor = $this->validForMinutes % 60 === 0
            ? trans_choice('{1} 1 hour|[2,*] :count hours', intdiv($this->validForMinutes, 60))
            : trans_choice('{1} 1 minute|[2,*] :count minutes', $this->validForMinutes);

        return (new MailMessage)
            ->subject("Your export of {$this->workspaceName} is ready")
            ->line("The export of {$this->workspaceName} (Bookmarks, Digests, tags, Content and stored originals) is ready.")
            ->action('Download the export', $this->downloadUrl)
            ->line("This link works for {$validFor}, for Owners of the Workspace only.");
    }
}
