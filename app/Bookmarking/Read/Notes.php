<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side: a Bookmark's Note, for other contexts (e.g. Search indexing).
 */
final readonly class Notes
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Null when the Bookmark has no Note, does not exist or belongs to another Workspace.
     */
    public function find(WorkspaceId $workspaceId, string $bookmarkId): ?string
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        /** @var ?string $note */
        $note = $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->where('id', $bookmarkId)
            ->value('note');

        return $note;
    }
}
