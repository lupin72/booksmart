<?php

namespace Booksmart\Plugins\Import;

use Booksmart\Contracts\Plugins\Extensions;
use Booksmart\Contracts\Plugins\Plugin;

/**
 * Import browser bookmark exports and Pocket exports. Each file format is a
 * BookmarkSource of its own: add a format by adding a Source to extensions().
 */
final class ImportPlugin implements Plugin
{
    public function id(): string
    {
        return 'import';
    }

    public function name(): string
    {
        return 'Import';
    }

    public function description(): string
    {
        return 'Import bookmarks exported from a browser (Chrome, Firefox, Safari, Edge) or from Pocket. Folders and tags become User Tags.';
    }

    public function settings(): array
    {
        return [];
    }

    public function extensions(): Extensions
    {
        return new Extensions(
            bookmarkSources: [NetscapeBookmarksSource::class, PocketExportSource::class],
        );
    }
}
