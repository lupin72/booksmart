<?php

namespace App\Bookmarking\Infrastructure;

use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Domain\ProcessingStep;
use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * The Processing line in the `processing_line` table. Starting a Bookmark and
 * letting Bookmarks in both hold a PostgreSQL advisory lock on the
 * Workspace for the length of their transaction, so two workers can never
 * both take the last free slot, and a Bookmark that joins the line while
 * another finishes is always seen by whoever lets the next ones in.
 * Waiting Bookmarks are let in by the time they joined the line, those
 * Captured by hand before those an Import Captured.
 */
final readonly class DatabaseProcessingLine implements ProcessingLine
{
    public function __construct(private ConnectionInterface $db) {}

    public function startOrWait(WorkspaceId $workspaceId, BookmarkId $bookmarkId, int $limit, callable $start): bool
    {
        return $this->db->transaction(function () use ($workspaceId, $bookmarkId, $limit, $start): bool {
            $this->lock($workspaceId);

            if ($this->activeCount($workspaceId) >= $limit) {
                $this->db->table('processing_line')->insertOrIgnore([
                    'bookmark_id' => $bookmarkId->value,
                    'workspace_id' => $workspaceId->value,
                    'waiting_since' => now(),
                ]);

                return false;
            }

            $start();
            $this->db->table('processing_line')->where('bookmark_id', $bookmarkId->value)->delete();

            return true;
        });
    }

    public function letIn(WorkspaceId $workspaceId, int $limit): array
    {
        return $this->db->transaction(function () use ($workspaceId, $limit): array {
            $this->lock($workspaceId);

            $free = $limit - $this->activeCount($workspaceId);

            if ($free <= 0) {
                return [];
            }

            // Bookmarks Captured by hand go first, so a large Import never
            // holds up a new Capture for longer than the line's own slots.
            /** @var list<string> $ids */
            $ids = $this->db->table('processing_line')
                ->join('bookmarks', 'bookmarks.id', '=', 'processing_line.bookmark_id')
                ->where('processing_line.workspace_id', $workspaceId->value)
                ->orderByRaw('bookmarks.import_id is not null')
                ->orderBy('processing_line.waiting_since')
                ->orderBy('processing_line.bookmark_id')
                ->limit($free)
                ->pluck('processing_line.bookmark_id')
                ->all();

            $this->db->table('processing_line')->whereIn('bookmark_id', $ids)->delete();

            return array_map(BookmarkId::fromString(...), $ids);
        });
    }

    private function lock(WorkspaceId $workspaceId): void
    {
        $this->db->select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['processing-line:'.$workspaceId->value]);
    }

    /**
     * Bookmarks of the Workspace in the state of one of the Processing steps.
     */
    private function activeCount(WorkspaceId $workspaceId): int
    {
        return $this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->whereIn('processing_state', array_map(fn (ProcessingStep $step) => $step->state()->value, ProcessingStep::cases()))
            ->count();
    }
}
