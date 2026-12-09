<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Read side (ADR-0005): the Bookmarks of one Workspace, newest first, one
 * page at a time (for the API).
 */
final readonly class BookmarkPages
{
    public function __construct(private ConnectionInterface $db) {}

    public function page(WorkspaceId $workspaceId, int $page, int $perPage): BookmarkPage
    {
        $query = $this->db->table('bookmarks')->where('workspace_id', $workspaceId->value);
        $total = $query->count();

        /** @var list<object{id: string, url: string, title: ?string, content_type: ?string, image_url: ?string, processing_state: string, failed_step: ?string, failure_reason: ?string, created_at: string}> $rows */
        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get(['id', 'url', 'title', 'content_type', 'image_url', 'processing_state', 'failed_step', 'failure_reason', 'created_at'])
            ->all();

        $tags = BookmarkTags::of($this->db, $workspaceId, array_map(fn (object $row) => $row->id, $rows));

        return new BookmarkPage(
            bookmarks: array_map(fn (object $row) => new BookmarkListItem(
                id: $row->id,
                url: $row->url,
                title: $row->title,
                contentType: $row->content_type,
                imageUrl: $row->image_url,
                processing: new ProcessingView($row->processing_state, $row->failed_step, $row->failure_reason),
                tags: $tags[$row->id] ?? [],
                capturedAt: Carbon::parse($row->created_at)->toIso8601String(),
            ), $rows),
            page: $page,
            perPage: $perPage,
            total: $total,
        );
    }
}
