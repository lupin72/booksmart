<?php

namespace App\Identity\Domain;

interface InvitationRepository
{
    public function nextIdentity(): InvitationId;

    public function findByToken(string $token): ?Invitation;

    /**
     * Returns null when the Invitation does not exist in that Workspace.
     */
    public function findIn(WorkspaceId $workspaceId, InvitationId $id): ?Invitation;

    public function save(Invitation $invitation): void;

    public function delete(Invitation $invitation): void;

    /**
     * Withdraw every not-yet-accepted invitation for that email in that Workspace.
     */
    public function deletePendingFor(WorkspaceId $workspaceId, string $email): void;
}
