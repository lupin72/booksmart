<?php

namespace App\Bookmarking\Read;

final readonly class BookmarkDetail
{
    /**
     * @param  list<string>  $tags  every tag of the Bookmark
     * @param  list<string>  $userTags  the tags a Member added or confirmed
     */
    public function __construct(
        public string $id,
        public string $url,
        public ?string $title,
        public ?string $contentType,
        public ?string $author,
        public ?string $publishedAt,
        public ?string $language,
        public ?string $imageUrl,
        public ProcessingView $processing,
        public array $tags,
        public string $capturedAt,
        public array $userTags = [],
        public bool $favourite = false,
        public bool $read = false,
        public ?string $note = null,
        public ?string $flagReason = null,
    ) {}
}
