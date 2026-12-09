<?php

namespace App\Bookmarking\Read;

final readonly class BookmarkPage
{
    /**
     * @param  list<BookmarkListItem>  $bookmarks
     */
    public function __construct(
        public array $bookmarks,
        public int $page,
        public int $perPage,
        public int $total,
    ) {}

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
