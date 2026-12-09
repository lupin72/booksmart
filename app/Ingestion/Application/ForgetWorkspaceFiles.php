<?php

namespace App\Ingestion\Application;

use App\Identity\Application\WorkspaceDeleting;
use App\Ingestion\Infrastructure\OriginalFiles;

/**
 * Workspace deletion: removes every file Ingestion stored for the
 * Workspace's Bookmarks, including any a Bookmark deleted meanwhile left.
 */
final readonly class ForgetWorkspaceFiles
{
    public function __construct(private OriginalFiles $originals) {}

    public function handle(WorkspaceDeleting $event): void
    {
        $this->originals->forgetWorkspace($event->workspaceId);
    }
}
