<?php

namespace App\Ingestion\Infrastructure\Media;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Filesystem\Filesystem;

/**
 * The working directory holding a Bookmark's downloaded audio and its chunks.
 * It exists only until the Transcript does (story 21).
 */
final readonly class AudioFiles
{
    public function __construct(
        private Config $config,
        private Filesystem $files,
    ) {}

    /**
     * The Bookmark's directory, emptied and ready for a new download.
     */
    public function freshDirectory(string $bookmarkId): string
    {
        $directory = $this->directory($bookmarkId);

        $this->files->deleteDirectory($directory);
        $this->files->ensureDirectoryExists($directory);

        return $directory;
    }

    public function chunk(string $bookmarkId, int $position): string
    {
        return sprintf('%s/chunk-%03d.mp3', $this->directory($bookmarkId), $position);
    }

    public function delete(string $bookmarkId): void
    {
        $this->files->deleteDirectory($this->directory($bookmarkId));
    }

    private function directory(string $bookmarkId): string
    {
        return rtrim($this->config->string('booksmart.media.path'), '/').'/'.$bookmarkId;
    }
}
