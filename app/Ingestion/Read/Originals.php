<?php

namespace App\Ingestion\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side: the stored original file of a Bookmark (a PDF), for its detail
 * page and its download.
 */
final readonly class Originals
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Null when the Bookmark has no stored original or belongs to another Workspace.
     */
    public function find(WorkspaceId|string $workspaceId, string $bookmarkId): ?OriginalFile
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        /** @var object{disk: string, path: string, filename: string, media_type: string, size_bytes: int, page_count: ?int}|null $row */
        $row = $this->db->table('bookmark_originals')
            ->where('workspace_id', (string) $workspaceId)
            ->where('bookmark_id', $bookmarkId)
            ->first(['disk', 'path', 'filename', 'media_type', 'size_bytes', 'page_count']);

        if ($row === null) {
            return null;
        }

        return new OriginalFile(
            filename: $row->filename,
            mediaType: $row->media_type,
            sizeBytes: (int) $row->size_bytes,
            pageCount: $row->page_count === null ? null : (int) $row->page_count,
            disk: $row->disk,
            path: $row->path,
        );
    }
}
