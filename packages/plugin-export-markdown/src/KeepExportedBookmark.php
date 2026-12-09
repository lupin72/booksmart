<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\BookmarkTagsEdited;
use Booksmart\Contracts\Events\ReadyBookmark;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Keeps the Plugin's copy of the Workspace's Bookmarks up to date from the
 * public events: a Ready Bookmark is kept (again, after a Reprocess), its
 * Note and tag edits applied, a failed one left out of the export and a
 * deleted one forgotten.
 */
final readonly class KeepExportedBookmark implements ShouldQueue
{
    public function __construct(private ExportedBookmarks $bookmarks) {}

    public function handle(BookmarkEvent $event): void
    {
        match (true) {
            $event instanceof BookmarkIndexed => $event->bookmark === null
                ? null
                : $this->bookmarks->keep($event->workspaceId, $event->bookmarkId, $event->bookmark),
            $event instanceof BookmarkNoteEdited => $this->bookmarks->change(
                $event->bookmarkId,
                fn (ReadyBookmark $bookmark) => StoredBookmark::edit($bookmark, editNote: true, note: $event->note),
            ),
            $event instanceof BookmarkTagsEdited => $this->bookmarks->change(
                $event->bookmarkId,
                fn (ReadyBookmark $bookmark) => StoredBookmark::edit($bookmark, tags: $event->tags),
            ),
            $event instanceof BookmarkProcessingFailed => $this->bookmarks->setAside($event->bookmarkId),
            $event instanceof BookmarkDeleted => $this->bookmarks->forget($event->bookmarkId),
            default => null,
        };
    }
}
