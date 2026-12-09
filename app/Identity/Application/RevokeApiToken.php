<?php

namespace App\Identity\Application;

use App\Identity\Domain\WorkspaceId;
use App\Models\User;

/**
 * A Member revokes one of their API Tokens in the Workspace; it stops
 * working at once.
 */
final readonly class RevokeApiToken
{
    /**
     * @return bool false when the Member has no such token in the Workspace
     */
    public function handle(User $member, WorkspaceId $workspaceId, string $tokenId): bool
    {
        if (! ctype_digit($tokenId)) {
            return false;
        }

        return $member->tokens()
            ->where('workspace_id', $workspaceId->value)
            ->whereKey((int) $tokenId)
            ->delete() > 0;
    }
}
