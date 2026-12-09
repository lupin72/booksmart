<?php

namespace App\Bookmarking\Domain;

use Booksmart\Contracts\Events\BookmarkEvent;

/**
 * Internal event: a Pending Bookmark started its first Processing step (it is
 * now in the state of `$step`). Not part of `booksmart/contracts`: the public
 * events already mark every other change of Processing state.
 */
final readonly class ProcessingStepStarted implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $step,
    ) {}
}
