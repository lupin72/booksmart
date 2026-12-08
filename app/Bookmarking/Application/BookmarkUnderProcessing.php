<?php

namespace App\Bookmarking\Application;

use Booksmart\Contracts\ContentType;

/**
 * What a Processing step gets to know about the Bookmark it works on.
 * Metadata is null until Extraction has completed.
 */
final readonly class BookmarkUnderProcessing
{
    public function __construct(
        public string $id,
        public string $workspaceId,
        public string $url,
        public ?ContentType $contentType,
        public ?string $title,
        public ?string $language,
    ) {}
}
