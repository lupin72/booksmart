<?php

namespace App\Bookmarking\Application;

use App\Identity\Domain\WorkspaceId;

/**
 * A Member deletes a Bookmark for good (hard delete): its Content, Digest,
 * tags, Chunks, vectors and stored files are removed, whatever its Processing
 * state. Each context removes its own data on BookmarkDeleted.
 */
final readonly class DeleteBookmark
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId): void
    {
        $this->bookmarks->delete($this->bookmarks->get($workspaceId, $bookmarkId));
    }
}
