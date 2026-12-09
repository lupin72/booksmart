<?php

namespace App\Bookmarking\Read;

final readonly class BookmarkDetail
{
    /**
     * @param  list<string>  $tags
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
        public ?string $flagReason = null,
    ) {}
}
