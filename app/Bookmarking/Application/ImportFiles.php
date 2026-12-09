<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Import;
use App\Bookmarking\Domain\ImportId;
use App\Identity\Application\WorkspaceDeleting;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Sources\SourceFile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The files Members upload to Import, kept on `booksmart.imports.disk`
 * (a local disk: Sources read them by path) under
 * `imports/{workspace}/{import}` until the Import ends.
 */
final readonly class ImportFiles
{
    /**
     * Keep a copy of the uploaded file for the Import's background jobs.
     */
    public function keep(WorkspaceId $workspaceId, ImportId $importId, string $uploadedPath): void
    {
        $stream = fopen($uploadedPath, 'r');
        assert($stream !== false);

        try {
            $this->disk()->writeStream(self::path($workspaceId->value, $importId->value), $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function sourceFile(Import $import): SourceFile
    {
        return new SourceFile(
            $import->workspaceId->value,
            $this->disk()->path(self::path($import->workspaceId->value, $import->id->value)),
            $import->fileName,
        );
    }

    public function forget(Import $import): void
    {
        $this->disk()->delete(self::path($import->workspaceId->value, $import->id->value));
    }

    /**
     * A Workspace being deleted takes the files of its Imports with it.
     */
    public function handle(WorkspaceDeleting $event): void
    {
        $this->disk()->deleteDirectory("imports/{$event->workspaceId}");
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('booksmart.imports.disk'));
    }

    private static function path(string $workspaceId, string $importId): string
    {
        return "imports/{$workspaceId}/{$importId}";
    }
}
