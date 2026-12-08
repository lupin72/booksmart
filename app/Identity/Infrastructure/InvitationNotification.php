<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email carrying an invitation link to join a Workspace.
 */
class InvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly Role $role,
        public readonly string $link,
        public readonly int $validForDays,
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
        $role = $this->role === Role::Owner ? 'an Owner' : 'a Member';

        return (new MailMessage)
            ->subject("You are invited to {$this->workspaceName}")
            ->line("You have been invited to join {$this->workspaceName} on ".config()->string('app.name')." as {$role}.")
            ->action('Accept the invitation', $this->link)
            ->line("This link works once and expires in {$this->validForDays} days.");
    }
}
