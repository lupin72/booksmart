<?php

namespace App\Bookmarking\Application;

use Booksmart\Contracts\Events\BookmarkEvent;

/**
 * A Pending Bookmark that waited in line for a free Processing slot of its
 * Workspace may start now. Starts the first Processing step, whose job must
 * listen to it besides BookmarkCaptured and BookmarkProcessingResumed.
 *
 * Internal to the core: Plugins see the Bookmark start through the events
 * of its steps.
 */
final readonly class WaitingBookmarkLetIn implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
