<?php

namespace App\Enrichment\Application;

use Booksmart\Contracts\Events\BookmarkDeleted;
use Illuminate\Database\ConnectionInterface;

/**
 * Hard delete: the Usage of a deleted Bookmark no longer points at it. The
 * tokens were consumed all the same, so the Workspace's totals keep them.
 */
final readonly class UnlinkDeletedBookmarkUsage
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(BookmarkDeleted $event): void
    {
        $this->db->table('usage_records')
            ->where('workspace_id', $event->workspaceId)
            ->where('bookmark_id', $event->bookmarkId)
            ->update(['bookmark_id' => null]);
    }
}
