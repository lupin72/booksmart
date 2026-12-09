<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\ImportId;
use App\Bookmarking\Domain\ImportRepository;
use App\Bookmarking\Domain\ImportStoppedMeanwhile;
use App\Identity\Domain\WorkspaceId;

/**
 * A Member cancels a running Import of the Workspace: the entries Captured
 * so far stay, the rest of the file is not read and the file is deleted.
 * An Import that already ended is left as it is.
 */
final readonly class CancelImport
{
    public function __construct(
        private ImportRepository $imports,
        private ImportFiles $files,
    ) {}

    /**
     * @throws ImportNotFound when the Workspace has no such Import
     */
    public function handle(WorkspaceId $workspaceId, ImportId $importId): void
    {
        $import = $this->imports->find($importId);

        if ($import === null || ! $import->workspaceId->equals($workspaceId)) {
            throw new ImportNotFound($importId);
        }

        if (! $import->isRunning()) {
            return;
        }

        $import->cancel();

        try {
            $this->imports->save($import);
        } catch (ImportStoppedMeanwhile) {
            return;
        }

        $this->files->forget($import);
    }
}
