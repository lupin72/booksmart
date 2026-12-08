<?php

namespace Booksmart\Contracts\Ingestion;

use Booksmart\Contracts\ContentType;
use DateTimeImmutable;

/**
 * The result of Extraction: the readable Content and what is known about it.
 */
final readonly class ExtractedContent
{
    /**
     * @param  string  $content  the full readable text (or Transcript)
     * @param  ?string  $language  ISO 639-1 code of the Content's language, when known
     */
    public function __construct(
        public ContentType $contentType,
        public string $title,
        public string $content,
        public ?string $author = null,
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $language = null,
        public ?string $imageUrl = null,
    ) {}
}
