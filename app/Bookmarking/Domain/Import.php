<?php

namespace App\Bookmarking\Domain;

use App\Identity\Domain\WorkspaceId;
use LogicException;

/**
 * An Import: Capturing every entry of a file read through a Source, a batch
 * at a time in the background. It counts what happened to each entry, in
 * the file's order, so the count of entries done is also where the next
 * batch starts.
 */
final class Import
{
    private function __construct(
        public readonly ImportId $id,
        public readonly WorkspaceId $workspaceId,
        public readonly string $source,
        public readonly string $sourceName,
        public readonly string $fileName,
        public readonly int $total,
        private ImportStatus $status = ImportStatus::Running,
        private int $captured = 0,
        private int $alreadySaved = 0,
        private int $invalid = 0,
        private ?string $failureReason = null,
    ) {}

    /**
     * @param  string  $source  "{plugin id}/{source id}"
     * @param  int  $total  how many entries the Source found in the file
     */
    public static function start(ImportId $id, WorkspaceId $workspaceId, string $source, string $sourceName, string $fileName, int $total): self
    {
        return new self($id, $workspaceId, $source, $sourceName, $fileName, max(0, $total));
    }

    /**
     * Rebuild an Import from storage. Only repositories call this.
     */
    public static function reconstitute(
        ImportId $id,
        WorkspaceId $workspaceId,
        string $source,
        string $sourceName,
        string $fileName,
        int $total,
        ImportStatus $status,
        int $captured,
        int $alreadySaved,
        int $invalid,
        ?string $failureReason,
    ): self {
        return new self($id, $workspaceId, $source, $sourceName, $fileName, $total, $status, $captured, $alreadySaved, $invalid, $failureReason);
    }

    public function status(): ImportStatus
    {
        return $this->status;
    }

    public function isRunning(): bool
    {
        return $this->status === ImportStatus::Running;
    }

    /**
     * Entries Captured as new Bookmarks.
     */
    public function captured(): int
    {
        return $this->captured;
    }

    /**
     * Entries skipped because the Workspace already has their Canonical URL.
     */
    public function alreadySaved(): int
    {
        return $this->alreadySaved;
    }

    /**
     * Entries refused: not an http(s) address.
     */
    public function invalid(): int
    {
        return $this->invalid;
    }

    /**
     * Entries done so far; the next batch starts after them.
     */
    public function processed(): int
    {
        return $this->captured + $this->alreadySaved + $this->invalid;
    }

    public function failureReason(): ?string
    {
        return $this->failureReason;
    }

    public function entryCaptured(): void
    {
        $this->ensureRunning();
        $this->captured++;
    }

    public function entryAlreadySaved(): void
    {
        $this->ensureRunning();
        $this->alreadySaved++;
    }

    public function entryInvalid(): void
    {
        $this->ensureRunning();
        $this->invalid++;
    }

    /**
     * Every entry of the file is done.
     */
    public function finish(): void
    {
        $this->ensureRunning();
        $this->status = ImportStatus::Finished;
    }

    /**
     * Stop the Import; the entries done so far stay Captured.
     */
    public function fail(string $reason): void
    {
        $this->ensureRunning();
        $this->status = ImportStatus::Failed;
        $this->failureReason = $reason;
    }

    /**
     * A Member stopped the Import; the entries done so far stay Captured.
     */
    public function cancel(): void
    {
        $this->ensureRunning();
        $this->status = ImportStatus::Cancelled;
    }

    private function ensureRunning(): void
    {
        if (! $this->isRunning()) {
            throw new LogicException("Import [{$this->id}] is no longer running.");
        }
    }
}
