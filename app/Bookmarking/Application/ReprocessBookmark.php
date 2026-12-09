<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\InvalidProcessingTransition;
use App\Identity\Domain\WorkspaceId;

/**
 * Reprocess: run Processing again from Extraction, ending with a fresh
 * Digest. User Tags are kept; Suggested Tags may be replaced.
 */
final readonly class ReprocessBookmark
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     * @throws InvalidProcessingTransition when the Bookmark is still being processed
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->reprocess());
    }
}
