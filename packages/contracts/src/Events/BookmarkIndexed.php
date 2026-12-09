<?php

namespace Booksmart\Contracts\Events;

/**
 * Indexing for Search completed: the Bookmark's Chunks, embeddings and
 * full-text vectors are stored, and the Bookmark is Ready.
 */
final readonly class BookmarkIndexed implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
