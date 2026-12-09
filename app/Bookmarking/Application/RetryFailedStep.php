<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\InvalidProcessingTransition;
use App\Identity\Domain\WorkspaceId;

/**
 * Retry: run again only the step a Failed Bookmark failed at. The step's job
 * starts on the BookmarkProcessingResumed event; earlier steps are not redone.
 */
final readonly class RetryFailedStep
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     * @throws InvalidProcessingTransition when the Bookmark is not Failed
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId): void
    {
        $this->bookmarks->change($workspaceId, $bookmarkId, fn (Bookmark $bookmark) => $bookmark->retry());
    }
}
