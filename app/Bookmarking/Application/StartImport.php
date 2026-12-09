<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Import;
use App\Bookmarking\Domain\ImportRepository;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;

/**
 * Import: read the uploaded file through the Source once (refusing a file
 * it cannot read, and counting its entries), keep it, and let ContinueImport
 * Capture its entries in the background, a batch at a time.
 */
final readonly class StartImport
{
    public function __construct(
        private ImportRepository $imports,
        private ImportFiles $files,
    ) {}

    /**
     * @param  string  $sourceId  "{plugin id}/{source id}"
     * @param  string  $uploadedPath  the uploaded file, on local disk
     * @param  string  $fileName  its name on the Member's device
     *
     * @throws SourceUnreadable
     */
    public function handle(WorkspaceId $workspaceId, string $sourceId, BookmarkSource $source, string $uploadedPath, string $fileName): Import
    {
        $total = 0;

        foreach ($source->entries(new SourceFile($workspaceId->value, $uploadedPath, $fileName)) as $_) {
            $total++;
        }

        $import = Import::start($this->imports->nextIdentity(), $workspaceId, $sourceId, $source->name(), $fileName, $total);

        $this->files->keep($workspaceId, $import->id, $uploadedPath);
        $this->imports->save($import);

        ContinueImport::dispatch($import->id->value);

        return $import;
    }
}
