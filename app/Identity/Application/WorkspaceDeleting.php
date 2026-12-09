<?php

namespace App\Identity\Application;

/**
 * An Owner is deleting the Workspace. Dispatched (synchronously) before the
 * Workspace's rows go: each context removes what it keeps outside the
 * database (stored files) and tells its listeners (e.g. BookmarkDeleted for
 * every Bookmark). Internal to the core, not a public event.
 */
final readonly class WorkspaceDeleting
{
    public function __construct(public string $workspaceId) {}
}
