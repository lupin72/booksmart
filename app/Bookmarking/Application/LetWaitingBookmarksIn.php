<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ProcessingLine;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Events\BookmarkEvent;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * When a Bookmark leaves active Processing (Ready or Failed), lets the
 * Bookmarks of its Workspace that waited longest into the free slots.
 */
final readonly class LetWaitingBookmarksIn
{
    public function __construct(
        private ProcessingLine $line,
        private BookmarkRepository $bookmarks,
        private Dispatcher $events,
    ) {}

    public function handle(BookmarkEvent $event): void
    {
        $workspaceId = WorkspaceId::fromString($event->workspaceId);

        foreach ($this->line->letIn($workspaceId, ProcessingSteps::concurrencyPerWorkspace()) as $bookmarkId) {
            $step = $this->bookmarks->find($bookmarkId)?->processing()->stepToStart();

            if ($step !== null) {
                $this->events->dispatch(new WaitingBookmarkLetIn($bookmarkId->value, $workspaceId->value, $step->value));
            }
        }
    }
}
