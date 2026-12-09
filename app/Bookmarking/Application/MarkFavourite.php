<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Identity\Domain\WorkspaceId;

/**
 * A Member marks a Bookmark as favourite, or unmarks it.
 */
final readonly class MarkFavourite
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId, bool $favourite): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->markFavourite($favourite));
    }
}
