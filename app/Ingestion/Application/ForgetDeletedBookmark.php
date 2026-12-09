<?php

namespace App\Ingestion\Application;

use App\Ingestion\Infrastructure\Media\AudioFiles;
use App\Ingestion\Infrastructure\OriginalFiles;
use Booksmart\Contracts\Events\BookmarkDeleted;

/**
 * Hard delete: removes the files Ingestion kept for a deleted Bookmark, its
 * stored original and any audio still being transcribed. Its rows (Content,
 * recording, audio chunks, original) went with the Bookmark.
 */
final readonly class ForgetDeletedBookmark
{
    public function __construct(
        private OriginalFiles $originals,
        private AudioFiles $audio,
    ) {}

    public function handle(BookmarkDeleted $event): void
    {
        $this->originals->forget($event->workspaceId, $event->bookmarkId);
        $this->audio->delete($event->bookmarkId);
    }
}
