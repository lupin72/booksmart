<?php

namespace App\Bookmarking\Application;

use App\Identity\Domain\WorkspaceId;

/**
 * A Member adds, changes or clears the personal Note of a Bookmark.
 */
final readonly class EditNote
{
    public function __construct(private WorkspaceBookmarks $bookmarks) {}

    /**
     * @throws BookmarkNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $bookmarkId, ?string $note): void
    {
        $bookmark = $this->bookmarks->get($workspaceId, $bookmarkId);
        $bookmark->editNote($note);
        $this->bookmarks->save($bookmark);
    }
}
