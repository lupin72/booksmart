<?php

namespace Booksmart\Contracts\Events;

/**
 * Extraction completed: the Bookmark has its Content and metadata and is now
 * Enriching. Starts Enrichment.
 */
final readonly class ContentExtracted implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
