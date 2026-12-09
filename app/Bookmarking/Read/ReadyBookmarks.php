<?php

namespace App\Bookmarking\Read;

use App\Bookmarking\Domain\ProcessingState;
use App\Enrichment\Read\Digests;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Events\ReadyBookmark;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side: a Bookmark with its Digest, as the public BookmarkIndexed event
 * hands it to Plugins when the Bookmark becomes Ready.
 */
final readonly class ReadyBookmarks
{
    public function __construct(
        private BookmarkDetails $details,
        private Digests $digests,
        private ConnectionInterface $db,
    ) {}

    /**
     * The ids of the Workspace's Ready Bookmarks, oldest first.
     *
     * @return list<string>
     */
    public function idsIn(WorkspaceId $workspaceId): array
    {
        /** @var list<string> */
        return $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->where('processing_state', ProcessingState::Ready->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    /**
     * Null when the Bookmark does not exist in the Workspace.
     */
    public function find(WorkspaceId $workspaceId, string $bookmarkId): ?ReadyBookmark
    {
        $detail = $this->details->find($workspaceId, $bookmarkId);

        if ($detail === null) {
            return null;
        }

        $digest = $this->digests->find($workspaceId, $bookmarkId);

        return new ReadyBookmark(
            url: $detail->url,
            title: $detail->title ?? $detail->url,
            contentType: ContentType::tryFrom((string) $detail->contentType) ?? ContentType::Article,
            capturedAt: new DateTimeImmutable($detail->capturedAt),
            tags: $detail->tags,
            note: $detail->note,
            summary: $digest?->summary,
            keyPoints: $digest->keyPoints ?? [],
            estimatedMinutes: $digest?->estimatedMinutes,
            customFields: $digest->customFields ?? [],
            author: $detail->author,
            publishedAt: $detail->publishedAt === null ? null : new DateTimeImmutable($detail->publishedAt),
            language: $detail->language,
        );
    }
}
