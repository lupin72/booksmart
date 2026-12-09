<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Exports\BookmarkExporter;
use Booksmart\Contracts\Exports\ExportFile;

/**
 * Exports, as JSON, the tags KeepBookmarkTags kept for the Workspace's
 * Bookmarks (Bookmark id => tags).
 */
final readonly class TagsExporter implements BookmarkExporter
{
    public function id(): string
    {
        return 'tags';
    }

    public function name(): string
    {
        return 'Tags (JSON)';
    }

    public function export(string $workspaceId): ExportFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'fixture-tags');
        file_put_contents($path, json_encode((object) (ReceivedEvents::$tags[$workspaceId] ?? []), JSON_THROW_ON_ERROR));

        return new ExportFile($path, 'fixture-tags.json', 'application/json');
    }
}
