<?php

namespace Booksmart\Contracts\Events;

/**
 * A Member added, changed or cleared the Bookmark's Note (e.g. to refresh a
 * Search index or an export). Since 1.1 it carries the Note after the edit
 * (`$note`, null when it was cleared).
 */
final readonly class BookmarkNoteEdited implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public ?string $note = null,
    ) {}
}
