<?php

namespace App\Identity\Infrastructure;

/**
 * One Workspace export an Owner asked for (a `workspace_exports` row).
 */
final readonly class WorkspaceExport
{
    public function __construct(
        public string $id,
        public string $workspaceId,
        public int $userId,
        public string $disk,
        public string $path,
        public bool $completed,
    ) {}
}
