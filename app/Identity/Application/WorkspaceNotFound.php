<?php

namespace App\Identity\Application;

use App\Identity\Domain\WorkspaceId;
use RuntimeException;

/**
 * Raised both when a Workspace does not exist and when the user is not one of
 * its Members, so callers cannot tell the two apart (no existence leak).
 */
final class WorkspaceNotFound extends RuntimeException
{
    public function __construct(public readonly WorkspaceId $id)
    {
        parent::__construct("Workspace [{$id}] not found.");
    }
}
