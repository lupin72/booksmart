<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Illuminate\Support\Str;

/**
 * A filesystem-safe Markdown file name for a Bookmark: its title as an ASCII
 * slug, then a short hash of the Bookmark id that keeps names unique. The
 * Plugin picks it once and keeps it, so it does not change with the title.
 */
final class FileName
{
    private const int MAX_SLUG_LENGTH = 80;

    public static function for(string $bookmarkId, string $title): string
    {
        $slug = trim(Str::limit(Str::slug($title), self::MAX_SLUG_LENGTH, ''), '-');

        return ($slug === '' ? 'bookmark' : $slug).'-'.substr(hash('sha256', $bookmarkId), 0, 8).'.md';
    }
}
