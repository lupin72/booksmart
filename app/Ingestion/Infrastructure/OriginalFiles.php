<?php

namespace App\Ingestion\Infrastructure;

use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;

/**
 * Keeps the original file a Bookmark's Content was extracted from (a PDF) on
 * the configured disk, under the Workspace's directory. Storing it again
 * (Retry, Reprocess) replaces the previous file.
 */
final readonly class OriginalFiles
{
    public function __construct(
        private ConnectionInterface $db,
        private Filesystems $filesystems,
        private string $disk,
    ) {}

    public function put(string $workspaceId, string $bookmarkId, string $contents, string $filename, string $mediaType, ?int $pageCount): void
    {
        $path = "workspaces/{$workspaceId}/bookmarks/{$bookmarkId}/original";
        $this->filesystems->disk($this->disk)->put($path, $contents);

        $now = now();

        $this->db->table('bookmark_originals')->upsert(
            [[
                'bookmark_id' => $bookmarkId,
                'workspace_id' => $workspaceId,
                'disk' => $this->disk,
                'path' => $path,
                'filename' => $filename,
                'media_type' => $mediaType,
                'size_bytes' => strlen($contents),
                'page_count' => $pageCount,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['bookmark_id'],
            ['disk', 'path', 'filename', 'media_type', 'size_bytes', 'page_count', 'updated_at'],
        );
    }
}
