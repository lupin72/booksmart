<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Read side (ADR-0005): the Bookmarks of one Workspace, newest first.
 */
final readonly class BookmarkList
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<BookmarkListItem>
     */
    public function inWorkspace(WorkspaceId $workspaceId): array
    {
        /** @var list<object{id: string, url: string, title: ?string, content_type: ?string, image_url: ?string, processing_state: string, failed_step: ?string, failure_reason: ?string, created_at: string, flag_reason: ?string}> $rows */
        $rows = $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'url', 'title', 'content_type', 'image_url', 'processing_state', 'failed_step', 'failure_reason', 'created_at', 'flag_reason'])
            ->all();

        $tags = BookmarkTags::of($this->db, $workspaceId, array_map(fn (object $row) => $row->id, $rows));

        return array_map(fn (object $row) => new BookmarkListItem(
            id: $row->id,
            url: $row->url,
            title: $row->title,
            contentType: $row->content_type,
            imageUrl: $row->image_url,
            processing: new ProcessingView($row->processing_state, $row->failed_step, $row->failure_reason),
            tags: $tags[$row->id] ?? [],
            capturedAt: Carbon::parse($row->created_at)->toIso8601String(),
            flagReason: $row->flag_reason,
        ), $rows);
    }
}
