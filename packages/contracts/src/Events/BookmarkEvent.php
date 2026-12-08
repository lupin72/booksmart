<?php

namespace Booksmart\Contracts\Events;

/**
 * A public domain event about one Bookmark. Plugins listen to these with
 * Laravel's event dispatcher (`Event::listen(BookmarkEnriched::class, ...)`),
 * queued listeners included: every event carries only scalar ids.
 */
interface BookmarkEvent
{
    public string $bookmarkId { get; }

    public string $workspaceId { get; }
}
