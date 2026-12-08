<?php

namespace App\Ingestion\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side: a Bookmark's Content, for its detail page and for Enrichment.
 */
final readonly class Contents
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Null when there is no Content yet or the Bookmark belongs to another Workspace.
     */
    public function find(WorkspaceId|string $workspaceId, string $bookmarkId): ?string
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        /** @var ?string $content */
        $content = $this->db->table('bookmark_contents')
            ->where('workspace_id', (string) $workspaceId)
            ->where('bookmark_id', $bookmarkId)
            ->value('content');

        return $content;
    }
}
