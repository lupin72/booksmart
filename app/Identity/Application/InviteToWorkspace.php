<?php

namespace App\Identity\Application;

use App\Identity\Domain\Invitation;
use App\Identity\Domain\InvitationRepository;
use App\Identity\Domain\Role;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\InvitationNotification;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * An Owner invites an email address to their Workspace with a role. Any
 * earlier pending invitation for that address is replaced, so only the
 * latest link works.
 */
final readonly class InviteToWorkspace
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private InvitationRepository $invitations,
    ) {}

    /**
     * @throws WorkspaceNotFound
     * @throws AlreadyAMember when a user with that email already belongs to the Workspace
     */
    public function handle(WorkspaceId $workspaceId, string $email, Role $role): Invitation
    {
        $workspace = $this->workspaces->find($workspaceId) ?? throw new WorkspaceNotFound($workspaceId);

        $existing = User::query()->whereRaw('lower(email) = ?', [Invitation::normaliseEmail($email)])->value('id');

        if (is_int($existing) && $workspace->hasMember(new UserId($existing))) {
            throw new AlreadyAMember;
        }

        $days = config()->integer('booksmart.invitations.expire_after_days');
        $token = Str::random(48);

        $invitation = Invitation::issue(
            $this->invitations->nextIdentity(),
            $workspaceId,
            $email,
            $role,
            $token,
            new DateTimeImmutable("+{$days} days"),
        );

        $this->invitations->deletePendingFor($workspaceId, $invitation->email);
        $this->invitations->save($invitation);

        Notification::route('mail', $invitation->email)->notify(new InvitationNotification(
            workspaceName: $workspace->name(),
            role: $role,
            link: route('invitations.show', $token),
            validForDays: $days,
        ));

        return $invitation;
    }
}
