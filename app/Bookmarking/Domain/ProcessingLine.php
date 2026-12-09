<?php

namespace App\Bookmarking\Domain;

use App\Identity\Domain\WorkspaceId;

/**
 * The line of Pending Bookmarks waiting for their Workspace to have a free
 * Processing slot. A Workspace never has more than its limit of Bookmarks in
 * active Processing (Extracting or Enriching); the others wait here, longest
 * waiting first, so one Workspace's backlog never holds up another's.
 */
interface ProcessingLine
{
    /**
     * Start Processing a Pending Bookmark if its Workspace has fewer than
     * `$limit` Bookmarks in active Processing: `$start` (which moves the
     * Bookmark to its first step and saves it) runs while no other Bookmark
     * of the Workspace can start, and the Bookmark leaves the line. Otherwise
     * the Bookmark waits in line, keeping its place if it already was.
     *
     * @param  callable(): void  $start
     * @return bool whether the Bookmark started
     */
    public function startOrWait(WorkspaceId $workspaceId, BookmarkId $bookmarkId, int $limit, callable $start): bool;

    /**
     * Take out of the line the longest-waiting Bookmarks of the Workspace
     * that fit its free Processing slots, so their first step can start.
     * Bookmarks Captured by hand go before those an Import Captured.
     *
     * @return list<BookmarkId>
     */
    public function letIn(WorkspaceId $workspaceId, int $limit): array;
}
