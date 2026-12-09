<?php

namespace App\Bookmarking\Infrastructure;

use App\Bookmarking\Domain\Import;
use App\Bookmarking\Domain\ImportId;
use App\Bookmarking\Domain\ImportRepository;
use App\Bookmarking\Domain\ImportStatus;
use App\Bookmarking\Domain\ImportStoppedMeanwhile;
use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Persists the Import aggregate in the `imports` table.
 */
final readonly class DatabaseImportRepository implements ImportRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function nextIdentity(): ImportId
    {
        return ImportId::fromString(Str::uuid7()->toString());
    }

    public function find(ImportId $id): ?Import
    {
        /** @var ?object{id: string, workspace_id: string, source: string, source_name: string, file_name: string, status: string, total: int, captured: int, already_saved: int, invalid: int, failure_reason: ?string} $row */
        $row = $this->db->table('imports')->where('id', $id->value)->first();

        if ($row === null) {
            return null;
        }

        return Import::reconstitute(
            id: ImportId::fromString($row->id),
            workspaceId: WorkspaceId::fromString($row->workspace_id),
            source: $row->source,
            sourceName: $row->source_name,
            fileName: $row->file_name,
            total: (int) $row->total,
            status: ImportStatus::from($row->status),
            captured: (int) $row->captured,
            alreadySaved: (int) $row->already_saved,
            invalid: (int) $row->invalid,
            failureReason: $row->failure_reason,
        );
    }

    public function save(Import $import): void
    {
        $now = now();
        $row = [
            'id' => $import->id->value,
            'workspace_id' => $import->workspaceId->value,
            'source' => $import->source,
            'source_name' => $import->sourceName,
            'file_name' => $import->fileName,
            'status' => $import->status()->value,
            'total' => $import->total,
            'captured' => $import->captured(),
            'already_saved' => $import->alreadySaved(),
            'invalid' => $import->invalid(),
            'failure_reason' => $import->failureReason(),
            'updated_at' => $now,
        ];

        // Only a running Import changes: one cancelled meanwhile stays cancelled.
        $updated = $this->db->table('imports')
            ->where('id', $import->id->value)
            ->where('status', ImportStatus::Running->value)
            ->update($row);

        if ($updated > 0) {
            return;
        }

        if ($this->db->table('imports')->where('id', $import->id->value)->exists()) {
            throw new ImportStoppedMeanwhile($import->id);
        }

        $this->db->table('imports')->insert([...$row, 'created_at' => $now]);
    }
}
