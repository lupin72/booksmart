<?php

namespace App\Identity\Domain;

interface WorkspaceRepository
{
    public function nextIdentity(): WorkspaceId;

    /**
     * Returns null when the Workspace does not exist.
     */
    public function find(WorkspaceId $id): ?Workspace;

    /**
     * Insert or update the Workspace and replace its memberships.
     */
    public function save(Workspace $workspace): void;
}
