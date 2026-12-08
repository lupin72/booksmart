<?php

namespace Booksmart\Contracts\Ingestion;

/**
 * The Bookmark to extract.
 */
final readonly class ExtractionRequest
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $url,
    ) {}
}
