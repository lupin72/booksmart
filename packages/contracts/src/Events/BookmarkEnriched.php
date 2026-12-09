<?php

namespace Booksmart\Contracts\Events;

/**
 * Enrichment completed: the Bookmark has a Digest and is being indexed for
 * Search next (BookmarkIndexed follows when it is Ready).
 */
final readonly class BookmarkEnriched implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
