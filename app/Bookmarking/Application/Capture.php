<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\BookmarkId;

/**
 * The outcome of a Capture: the Bookmark, and whether it existed already.
 */
final readonly class Capture
{
    public function __construct(
        public BookmarkId $bookmarkId,
        public bool $alreadyCaptured,
    ) {}
}
