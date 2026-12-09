<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Read side (ADR-0005): one Bookmark of a Workspace, for its detail page.
 */
final readonly class BookmarkDetails
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Every Bookmark of the Workspace, oldest first, read a few at a time
     * (e.g. for the Workspace export).
     *
     * @return iterable<BookmarkDetail>
     */
    public function allIn(WorkspaceId $workspaceId): iterable
    {
        $ids = $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->select('id')
            ->lazyById(100);

        foreach ($ids as $row) {
            /** @var object{id: string} $row */
            $detail = $this->find($workspaceId, $row->id);

            if ($detail !== null) {
                yield $detail;
            }
        }
    }

    /**
     * Null when the Bookmark does not exist or belongs to another Workspace.
     */
    public function find(WorkspaceId $workspaceId, string $bookmarkId): ?BookmarkDetail
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        /** @var object{id: string, url: string, title: ?string, content_type: ?string, author: ?string, published_at: ?string, language: ?string, image_url: ?string, processing_state: string, failed_step: ?string, failure_reason: ?string, is_favourite: bool, is_read: bool, note: ?string, created_at: string, flag_reason: ?string}|null $row */
        $row = $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->where('id', $bookmarkId)
            ->first(['id', 'url', 'title', 'content_type', 'author', 'published_at', 'language', 'image_url', 'processing_state', 'failed_step', 'failure_reason', 'is_favourite', 'is_read', 'note', 'created_at', 'flag_reason']);

        if ($row === null) {
            return null;
        }

        return new BookmarkDetail(
            id: $row->id,
            url: $row->url,
            title: $row->title,
            contentType: $row->content_type,
            author: $row->author,
            publishedAt: $row->published_at === null ? null : Carbon::parse($row->published_at)->toDateString(),
            language: $row->language,
            imageUrl: $row->image_url,
            processing: new ProcessingView($row->processing_state, $row->failed_step, $row->failure_reason),
            tags: BookmarkTags::of($this->db, $workspaceId, [$row->id])[$row->id] ?? [],
            capturedAt: Carbon::parse($row->created_at)->toIso8601String(),
            favourite: (bool) $row->is_favourite,
            read: (bool) $row->is_read,
            note: $row->note,
            flagReason: $row->flag_reason,
            userTags: BookmarkTags::of($this->db, $workspaceId, [$row->id], kind: 'user')[$row->id] ?? [],
        );
    }
}
