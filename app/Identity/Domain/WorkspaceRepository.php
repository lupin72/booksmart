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
     * Like find(), but locks the Workspace until the surrounding transaction
     * ends, so concurrent membership changes cannot break its invariants.
     */
    public function findForUpdate(WorkspaceId $id): ?Workspace;

    /**
     * Insert or update the Workspace and replace its memberships.
     */
    public function save(Workspace $workspace): void;

    /**
     * Remove the Workspace, its memberships and every row it owns.
     */
    public function delete(WorkspaceId $id): void;
}
