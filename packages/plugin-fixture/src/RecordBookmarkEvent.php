<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Plugins\PluginSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use ReflectionClass;

/**
 * A queued listener of every public Bookmark event: notes what it received
 * in ReceivedEvents, with the Workspace's greeting setting.
 */
final readonly class RecordBookmarkEvent implements ShouldQueue
{
    public function __construct(private PluginSettings $settings) {}

    public function handle(BookmarkEvent $event): void
    {
        ReceivedEvents::$events[] = [
            'event' => (new ReflectionClass($event))->getShortName(),
            'bookmarkId' => $event->bookmarkId,
            'workspaceId' => $event->workspaceId,
            'greeting' => $this->settings->forWorkspace($event->workspaceId)['greeting'] ?? null,
        ];
    }
}
