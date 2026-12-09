<?php

namespace Booksmart\Contracts\Events;

/**
 * Processing of the Bookmark starts again at `$step` (e.g. "extracting",
 * "enriching", "indexing"): either a Member retried the step that failed, or the Bookmark
 * is Reprocessed (`$reprocess` is true; the step is then always the first one).
 * Starts that step again.
 */
final readonly class BookmarkProcessingResumed implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $step,
        public bool $reprocess,
    ) {}
}
