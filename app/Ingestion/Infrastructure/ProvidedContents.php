<?php

namespace App\Ingestion\Infrastructure;

use Illuminate\Database\ConnectionInterface;

/**
 * The Provided Content of Bookmarks captured with one.
 */
final readonly class ProvidedContents
{
    public function __construct(private ConnectionInterface $db) {}

    public function put(string $workspaceId, string $bookmarkId, string $html): void
    {
        $now = now();

        $this->db->table('provided_contents')->upsert(
            [['bookmark_id' => $bookmarkId, 'workspace_id' => $workspaceId, 'html' => $html, 'created_at' => $now, 'updated_at' => $now]],
            ['bookmark_id'],
            ['html', 'updated_at'],
        );
    }

    public function find(string $bookmarkId): ?string
    {
        $html = $this->db->table('provided_contents')->where('bookmark_id', $bookmarkId)->value('html');

        return is_string($html) ? $html : null;
    }
}
