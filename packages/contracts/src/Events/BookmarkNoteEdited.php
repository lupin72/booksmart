<?php

namespace Booksmart\Contracts\Events;

/**
 * A Member added, changed or cleared the Bookmark's Note (e.g. to refresh a
 * Search index or an export). The Note itself is read from the Bookmark.
 */
final readonly class BookmarkNoteEdited implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
