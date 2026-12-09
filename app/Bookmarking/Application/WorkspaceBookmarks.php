<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Identity\Domain\WorkspaceId;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;

/**
 * Loads one Bookmark of a Workspace for a Member's change, and saves it
 * afterwards, dispatching the events it recorded.
 */
final readonly class WorkspaceBookmarks
{
    public function __construct(
        private BookmarkRepository $bookmarks,
        private Dispatcher $events,
    ) {}

    /**
     * @throws BookmarkNotFound when the Bookmark is not in the Workspace
     */
    public function get(WorkspaceId $workspaceId, string $bookmarkId): Bookmark
    {
        return $this->find($workspaceId, $bookmarkId) ?? throw new BookmarkNotFound;
    }

    public function save(Bookmark $bookmark): void
    {
        $this->bookmarks->save($bookmark);

        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }
    }

    /**
     * Delete the Bookmark for good and dispatch BookmarkDeleted.
     */
    public function delete(Bookmark $bookmark): void
    {
        $bookmark->delete();
        $this->bookmarks->delete($bookmark);

        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }
    }

    private function find(WorkspaceId $workspaceId, string $bookmarkId): ?Bookmark
    {
        try {
            $bookmark = $this->bookmarks->find(BookmarkId::fromString($bookmarkId));
        } catch (InvalidArgumentException) {
            return null;
        }

        return $bookmark !== null && $bookmark->workspaceId->value === $workspaceId->value ? $bookmark : null;
    }
}
