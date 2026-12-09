<?php

namespace App\Bookmarking\Application;

use Booksmart\Contracts\Events\BookmarkEvent;

/**
 * A Pending Bookmark that waited in line for a free Processing slot of its
 * Workspace may start now, at `step`: the first step, or the step a Retry
 * resumes. Every step job listens to it (the base listener ignores it when
 * it names another step).
 *
 * Internal to the core: Plugins see the Bookmark start through the events
 * of its steps.
 */
final readonly class WaitingBookmarkLetIn implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $step,
    ) {}
}
