<?php

namespace Booksmart\Contracts\Events;

/**
 * A Processing step failed; the Bookmark is Failed at `$step` (e.g. "extracting",
 * "enriching") with a reason meant for the Member.
 */
final readonly class BookmarkProcessingFailed implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $step,
        public string $reason,
    ) {}
}
