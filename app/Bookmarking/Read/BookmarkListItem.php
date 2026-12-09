<?php

namespace App\Bookmarking\Read;

final readonly class BookmarkListItem
{
    /**
     * @param  list<string>  $tags
     */
    public function __construct(
        public string $id,
        public string $url,
        public ?string $title,
        public ?string $contentType,
        public ?string $imageUrl,
        public ProcessingView $processing,
        public array $tags,
        public string $capturedAt,
        public bool $favourite = false,
        public bool $read = false,
        public ?string $flagReason = null,
    ) {}
}
