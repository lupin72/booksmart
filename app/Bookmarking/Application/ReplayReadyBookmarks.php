<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Read\ReadyBookmarks;
use App\Identity\Application\PluginEnabled;
use App\Identity\Domain\WorkspaceId;
use App\Identity\PluginListeners;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A Plugin enabled for a Workspace receives BookmarkIndexed for every
 * Bookmark that was already Ready, as if each had just become Ready, so
 * what it keeps (e.g. an export) covers the whole Workspace, not only what
 * comes after. Only that Plugin receives them.
 */
final readonly class ReplayReadyBookmarks implements ShouldQueue
{
    public function __construct(
        private PluginListeners $listeners,
        private ReadyBookmarks $readyBookmarks,
    ) {}

    public function handle(PluginEnabled $enabled): void
    {
        if (! $this->listeners->listensTo($enabled->pluginId, BookmarkIndexed::class)) {
            return;
        }

        $workspaceId = WorkspaceId::fromString($enabled->workspaceId);

        foreach ($this->readyBookmarks->idsIn($workspaceId) as $bookmarkId) {
            $ready = $this->readyBookmarks->find($workspaceId, $bookmarkId);

            if ($ready !== null) {
                $this->listeners->deliver($enabled->pluginId, new BookmarkIndexed($bookmarkId, $workspaceId->value, $ready));
            }
        }
    }
}
