<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Exports\BookmarkExporter;
use Booksmart\Contracts\Exports\ExportFile;
use Illuminate\Support\Carbon;
use RuntimeException;
use ZipArchive;

/**
 * The export: a zip with one Markdown note per Ready Bookmark, to unzip
 * into an Obsidian vault. Downloading it again overwrites the same files.
 */
final readonly class ObsidianVault implements BookmarkExporter
{
    public function __construct(private ExportedBookmarks $bookmarks) {}

    public function id(): string
    {
        return 'obsidian';
    }

    public function name(): string
    {
        return 'Obsidian vault (Markdown)';
    }

    public function export(string $workspaceId): ExportFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'booksmart-obsidian-');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export archive could not be created.');
        }

        foreach ($this->bookmarks->readyIn($workspaceId) as $exported) {
            $zip->addFromString($exported['fileName'], MarkdownNote::render($exported['bookmarkId'], $exported['bookmark']));
        }

        $empty = $zip->count() === 0;
        $zip->close();

        if ($empty) {
            // ZipArchive writes no file for an empty archive: write the bare
            // end-of-central-directory record, which is an empty zip.
            file_put_contents($path, "PK\x05\x06".str_repeat("\0", 18));
        }

        return new ExportFile($path, 'booksmart-obsidian-'.Carbon::now()->format('Y-m-d').'.zip', 'application/zip');
    }
}
