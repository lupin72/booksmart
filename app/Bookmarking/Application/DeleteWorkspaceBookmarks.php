<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Identity\Application\WorkspaceDeleting;
use Illuminate\Database\ConnectionInterface;

/**
 * Deletes every Bookmark of a Workspace being deleted, one by one, so each
 * context (and every Plugin) gets BookmarkDeleted and removes what it keeps.
 */
final readonly class DeleteWorkspaceBookmarks
{
    public function __construct(
        private ConnectionInterface $db,
        private BookmarkRepository $bookmarks,
        private WorkspaceBookmarks $workspaceBookmarks,
    ) {}

    public function handle(WorkspaceDeleting $event): void
    {
        // Nobody waits in line any more: freeing slots lets no one in.
        $this->db->table('processing_line')->where('workspace_id', $event->workspaceId)->delete();

        $this->db->table('bookmarks')
            ->where('workspace_id', $event->workspaceId)
            ->select('id')
            ->lazyById(100)
            ->each(function (object $row): void {
                /** @var object{id: string} $row */
                $bookmark = $this->bookmarks->find(BookmarkId::fromString($row->id));

                if ($bookmark !== null) {
                    $this->workspaceBookmarks->delete($bookmark);
                }
            });
    }
}
