<?php

namespace Booksmart\Contracts\Events;

/**
 * A Member deleted the Bookmark, or its Workspace was deleted: it is gone for
 * good. A Plugin that keeps anything about the Bookmark (an exported file, a
 * copy elsewhere) removes it when it receives this event.
 */
final readonly class BookmarkDeleted implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
