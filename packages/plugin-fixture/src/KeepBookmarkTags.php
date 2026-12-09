<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Events\BookmarkTagsEdited;

/**
 * A listener of BookmarkTagsEdited: keeps the Bookmark's tags in
 * ReceivedEvents, which TagsExporter exports.
 */
final readonly class KeepBookmarkTags
{
    public function handle(BookmarkTagsEdited $event): void
    {
        ReceivedEvents::$tags[$event->workspaceId][$event->bookmarkId] = $event->tags;
    }
}
