<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Read side (ADR-0005): the Bookmarks of one Workspace, newest first,
 * narrowed by the list's filters.
 */
final readonly class BookmarkList
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<BookmarkListItem>
     */
    public function inWorkspace(WorkspaceId $workspaceId, BookmarkFilters $filters = new BookmarkFilters): array
    {
        /** @var list<object{id: string, url: string, title: ?string, content_type: ?string, image_url: ?string, processing_state: string, failed_step: ?string, failure_reason: ?string, is_favourite: bool, is_read: bool, created_at: string, flag_reason: ?string}> $rows */
        $rows = $this->filtered($workspaceId, $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'url', 'title', 'content_type', 'image_url', 'processing_state', 'failed_step', 'failure_reason', 'is_favourite', 'is_read', 'created_at', 'flag_reason'])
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
            favourite: (bool) $row->is_favourite,
            read: (bool) $row->is_read,
            flagReason: $row->flag_reason,
        ), $rows);
    }

    /**
     * The given Bookmarks (e.g. Search results) that pass the filters, in the given order.
     *
     * @param  list<string>  $bookmarkIds
     * @return list<string>
     */
    public function narrow(WorkspaceId $workspaceId, BookmarkFilters $filters, array $bookmarkIds): array
    {
        if ($bookmarkIds === [] || ! $filters->any()) {
            return $bookmarkIds;
        }

        $kept = [];

        foreach (array_chunk($bookmarkIds, 1000) as $batch) {
            /** @var list<string> $ids */
            $ids = $this->filtered($workspaceId, $filters)->whereIn('id', $batch)->pluck('id')->all();
            $kept = [...$kept, ...array_flip($ids)];
        }

        return array_values(array_filter($bookmarkIds, fn (string $id) => isset($kept[$id])));
    }

    private function filtered(WorkspaceId $workspaceId, BookmarkFilters $filters): Builder
    {
        return $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->when($filters->tag !== null, fn (Builder $query) => $query->whereExists(fn (Builder $tags) => $tags
                ->from('bookmark_tags')
                ->whereColumn('bookmark_tags.bookmark_id', 'bookmarks.id')
                ->where('bookmark_tags.workspace_id', $workspaceId->value)
                ->where('bookmark_tags.name', $filters->tag)))
            ->when($filters->type !== null, fn (Builder $query) => $query->where('content_type', $filters->type?->value))
            ->when($filters->favourite, fn (Builder $query) => $query->where('is_favourite', true))
            ->when($filters->read !== null, fn (Builder $query) => $query->where('is_read', $filters->read === 'read'))
            ->when($filters->state !== null, fn (Builder $query) => $query->where('processing_state', $filters->state?->value));
    }
}
