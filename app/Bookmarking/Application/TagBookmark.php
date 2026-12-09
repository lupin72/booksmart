<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Identity\Domain\WorkspaceId;
use InvalidArgumentException;

/**
 * A Member adds a tag to a Bookmark, or confirms a Suggested Tag: either way
 * it becomes a User Tag, which Reprocess never removes or replaces.
 */
final readonly class TagBookmark
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     * @throws InvalidArgumentException when the tag is blank
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId, string $tag): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->tag($tag));
    }
}
