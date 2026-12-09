<?php

namespace App\Ingestion\Infrastructure;

use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;

/**
 * Keeps the original file a Bookmark's Content was extracted from (a PDF) on
 * the configured disk, under the Workspace's directory. Storing it again
 * (Retry, Reprocess) replaces the previous file.
 *
 * The row is written before the file: a Bookmark deleted meanwhile refuses
 * the row (foreign key), so no file is left behind without one.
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
        $path = self::directory($workspaceId, $bookmarkId).'/original';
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

        $this->filesystems->disk($this->disk)->put($path, $contents);
    }

    /**
     * Delete every file kept for the Bookmark (hard delete).
     */
    public function forget(string $workspaceId, string $bookmarkId): void
    {
        $this->filesystems->disk($this->disk)->deleteDirectory(self::directory($workspaceId, $bookmarkId));
    }

    /**
     * Delete every file kept for the Workspace's Bookmarks (Workspace deletion).
     */
    public function forgetWorkspace(string $workspaceId): void
    {
        $this->filesystems->disk($this->disk)->deleteDirectory("workspaces/{$workspaceId}/bookmarks");
    }

    private static function directory(string $workspaceId, string $bookmarkId): string
    {
        return "workspaces/{$workspaceId}/bookmarks/{$bookmarkId}";
    }
}
