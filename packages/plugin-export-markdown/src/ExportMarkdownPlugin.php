<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\BookmarkTagsEdited;
use Booksmart\Contracts\Plugins\Extensions;
use Booksmart\Contracts\Plugins\Plugin;

final class ExportMarkdownPlugin implements Plugin
{
    public function id(): string
    {
        return 'export-markdown';
    }

    public function name(): string
    {
        return 'Obsidian export';
    }

    public function description(): string
    {
        return 'Download the Ready Bookmarks as Markdown files with frontmatter, Digest and Note, ready to drop into an Obsidian vault. Bookmarks become Ready in the export from the moment the Plugin is enabled.';
    }

    public function settings(): array
    {
        return [];
    }

    public function extensions(): Extensions
    {
        return new Extensions(
            listeners: array_fill_keys([
                BookmarkIndexed::class,
                BookmarkNoteEdited::class,
                BookmarkTagsEdited::class,
                BookmarkProcessingFailed::class,
                BookmarkDeleted::class,
            ], [KeepExportedBookmark::class]),
            bookmarkExporters: [ObsidianVault::class],
        );
    }
}
