<?php

namespace App\Ingestion\Infrastructure;

use Illuminate\Database\ConnectionInterface;

/**
 * Writes a Bookmark's extracted Content (replacing the previous one, so a
 * repeated Extraction is idempotent).
 */
final readonly class ContentStore
{
    public function __construct(private ConnectionInterface $db) {}

    public function put(string $workspaceId, string $bookmarkId, string $content): void
    {
        $now = now();

        $this->db->table('bookmark_contents')->upsert(
            [['bookmark_id' => $bookmarkId, 'workspace_id' => $workspaceId, 'content' => $content, 'created_at' => $now, 'updated_at' => $now]],
            ['bookmark_id'],
            ['content', 'updated_at'],
        );
    }
}
