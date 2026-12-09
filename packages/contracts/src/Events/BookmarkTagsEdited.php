<?php

namespace Booksmart\Contracts\Events;

/**
 * A Member added, confirmed or removed a tag of the Bookmark (since 1.1).
 * `$tags` are the Bookmark's tags after the edit, User Tags and Suggested
 * Tags, in alphabetical order. Enrichment replacing the Suggested Tags does
 * not send it: BookmarkIndexed follows with the new tags.
 */
final readonly class BookmarkTagsEdited implements BookmarkEvent
{
    /**
     * @param  list<string>  $tags
     */
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public array $tags,
    ) {}
}
