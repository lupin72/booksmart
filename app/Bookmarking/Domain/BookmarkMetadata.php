<?php

namespace App\Bookmarking\Domain;

use Booksmart\Contracts\ContentType;
use DateTimeImmutable;

/**
 * What Extraction learned about the page a Bookmark points at. The Content
 * itself belongs to Ingestion; the Bookmark keeps what it is listed and shown by.
 */
final readonly class BookmarkMetadata
{
    public function __construct(
        public ContentType $contentType,
        public string $title,
        public ?string $author = null,
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $language = null,
        public ?string $imageUrl = null,
    ) {}
}
