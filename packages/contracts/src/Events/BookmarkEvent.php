<?php

namespace Booksmart\Contracts\Events;

/**
 * A public domain event about one Bookmark. Plugins listen to these by
 * declaring listeners in their `Plugins\Extensions`
 * (`listeners: [BookmarkIndexed::class => [ExportBookmark::class]]`), which
 * then receive the events of the Workspaces that enabled the Plugin; queued
 * listeners work too, as every event carries only scalar ids.
 */
interface BookmarkEvent
{
    public string $bookmarkId { get; }

    public string $workspaceId { get; }
}
