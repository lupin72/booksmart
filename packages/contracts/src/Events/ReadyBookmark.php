<?php

namespace Booksmart\Contracts\Events;

use Booksmart\Contracts\ContentType;
use DateTimeImmutable;

/**
 * What a Bookmark is when it becomes Ready: its metadata, tags, Note and
 * Digest, as carried by BookmarkIndexed. A Plugin keeps its own copy of what
 * it needs from it (Plugins never read the core's storage).
 */
final readonly class ReadyBookmark
{
    /**
     * @param  list<string>  $tags  every tag of the Bookmark, User Tags and Suggested Tags, in alphabetical order
     * @param  ?string  $note  the Member's Note, null when there is none
     * @param  ?string  $summary  the Digest's summary, null when the Bookmark has no Digest
     * @param  list<string>  $keyPoints  the Digest's key points
     * @param  list<array{name: string, type: string, value: string|list<string>}>  $customFields  the Digest's Custom Fields as the Template defines them ("text" values are strings, "list" values lists of strings)
     */
    public function __construct(
        public string $url,
        public string $title,
        public ContentType $contentType,
        public DateTimeImmutable $capturedAt,
        public array $tags,
        public ?string $note,
        public ?string $summary,
        public array $keyPoints = [],
        public ?int $estimatedMinutes = null,
        public array $customFields = [],
        public ?string $author = null,
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $language = null,
    ) {}
}
