<?php

namespace Booksmart\Contracts\Ingestion;

/**
 * The Bookmark to extract.
 */
final readonly class ExtractionRequest
{
    /**
     * @param  ?string  $providedContent  (since 1.2) the HTML the Bookmark was Captured with, when a
     *                                    client (the browser extension, the API) or an Import's
     *                                    `SourceEntry` provided it; read it instead of fetching the URL
     */
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $url,
        public ?string $providedContent = null,
    ) {}
}
