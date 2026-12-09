<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * The latest Imports of a Workspace, newest first.
 */
final readonly class Imports
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<ImportProgress>
     */
    public function latestIn(WorkspaceId $workspaceId, int $limit = 3): array
    {
        /** @var list<object{id: string, source_name: string, file_name: string, status: 'running'|'finished'|'failed'|'cancelled', total: int, captured: int, already_saved: int, invalid: int, failure_reason: ?string, created_at: string}> $rows */
        $rows = $this->db->table('imports')
            ->where('workspace_id', $workspaceId->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all();

        return array_map(fn (object $row) => new ImportProgress(
            id: $row->id,
            source: $row->source_name,
            fileName: $row->file_name,
            status: $row->status,
            total: (int) $row->total,
            processed: (int) $row->captured + (int) $row->already_saved + (int) $row->invalid,
            captured: (int) $row->captured,
            alreadySaved: (int) $row->already_saved,
            invalid: (int) $row->invalid,
            failureReason: $row->failure_reason,
            startedAt: CarbonImmutable::parse($row->created_at)->toIso8601String(),
        ), $rows);
    }
}
