<?php

namespace App\Ingestion\Read;

use Illuminate\Database\ConnectionInterface;

/**
 * Read side: what is known about the recording behind a video or audio
 * Bookmark, e.g. for Enrichment's estimated listening time.
 */
final readonly class Recordings
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Null when the Bookmark is not a recording, its length is unknown, or it
     * belongs to another Workspace.
     */
    public function durationSeconds(string $workspaceId, string $bookmarkId): ?int
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        $seconds = $this->db->table('media_recordings')
            ->where('workspace_id', $workspaceId)
            ->where('bookmark_id', $bookmarkId)
            ->value('duration_seconds');

        return is_numeric($seconds) ? (int) $seconds : null;
    }
}
