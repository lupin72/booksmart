<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Identity\Domain\WorkspaceId;

/**
 * A Member marks a Bookmark as read, or back as unread.
 */
final readonly class MarkRead
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId, bool $read): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->markRead($read));
    }
}
