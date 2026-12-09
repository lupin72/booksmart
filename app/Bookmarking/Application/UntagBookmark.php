<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Identity\Domain\WorkspaceId;

/**
 * A Member removes a tag (User Tag or Suggested Tag) from a Bookmark.
 * Enrichment will not suggest it again.
 */
final readonly class UntagBookmark
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId, string $tag): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->untag($tag));
    }
}
