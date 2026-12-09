<?php

namespace Booksmart\Contracts\Events;

/**
 * A URL was Captured as a new Bookmark, which is now Pending. Starts Extraction.
 */
final readonly class BookmarkCaptured implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $url,
    ) {}
}
