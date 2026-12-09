<?php

namespace Booksmart\Contracts\Events;

/**
 * Indexing for Search completed: the Bookmark's Chunks, embeddings and
 * full-text vectors are stored, and the Bookmark is Ready. Since 1.1 it
 * carries the Ready Bookmark itself (`$bookmark`), so a Plugin can keep its
 * own copy (e.g. for an export); it is sent again after every Retry and
 * Reprocess that ends Ready.
 */
final readonly class BookmarkIndexed implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public ?ReadyBookmark $bookmark = null,
    ) {}
}
