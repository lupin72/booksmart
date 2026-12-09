<?php

namespace App\Identity\Application;

use App\Identity\Domain\InvitationId;
use App\Identity\Domain\InvitationNotPending;
use App\Identity\Domain\InvitationRepository;
use App\Identity\Domain\WorkspaceId;

/**
 * An Owner withdraws a pending invitation: its link stops working.
 */
final readonly class RevokeInvitation
{
    public function __construct(private InvitationRepository $invitations) {}

    /**
     * @throws InvitationNotPending when there is no such invitation in the Workspace
     */
    public function handle(WorkspaceId $workspaceId, InvitationId $id): void
    {
        $invitation = $this->invitations->findIn($workspaceId, $id) ?? throw new InvitationNotPending;

        $this->invitations->delete($invitation);
    }
}
