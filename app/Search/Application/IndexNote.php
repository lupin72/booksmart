<?php

namespace App\Search\Application;

use App\Bookmarking\Read\Notes;
use App\Identity\Domain\WorkspaceId;
use App\Search\Infrastructure\SearchIndex;
use Booksmart\Contracts\Events\BookmarkNoteEdited;

/**
 * Keeps the Note in the Bookmark's full-text document when a Member edits
 * it. A Bookmark not indexed yet gets its Note when the Indexing step runs.
 */
final readonly class IndexNote
{
    public function __construct(
        private Notes $notes,
        private SearchIndex $index,
    ) {}

    public function handle(BookmarkNoteEdited $event): void
    {
        $this->index->updateNote(
            $event->bookmarkId,
            $this->notes->find(WorkspaceId::fromString($event->workspaceId), $event->bookmarkId),
        );
    }
}
