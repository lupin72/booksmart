<?php

namespace App\Search\Read;

/**
 * A Bookmark found by Search, with the Chunk of its Content that matched
 * best (null when only its title or summary matched).
 */
final readonly class SearchResult
{
    public function __construct(
        public string $bookmarkId,
        public string $url,
        public ?string $title,
        public ?string $summary,
        public ?string $chunk,
    ) {}
}
