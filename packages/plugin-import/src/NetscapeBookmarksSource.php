<?php

namespace Booksmart\Plugins\Import;

use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceEntry;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * The bookmarks export of every browser (Chrome, Firefox, Safari, Edge...):
 * the Netscape bookmark file format, an HTML file of nested `<DL>` folders.
 *
 * Each `<A HREF>` is an entry. The names of the folders it sits in become
 * tags, except the browser's own top-level folders (bookmarks bar/toolbar,
 * other bookmarks), and so do the comma-separated names in its `TAGS`
 * attribute (Firefox, Pinboard, Delicious).
 */
final readonly class NetscapeBookmarksSource implements BookmarkSource
{
    private const string DOCTYPE = '<!DOCTYPE NETSCAPE-Bookmark-file-1>';

    /**
     * Attributes browsers put on their own top-level folders.
     */
    private const array BROWSER_FOLDERS = ['personal_toolbar_folder', 'unfiled_bookmarks_folder'];

    public function id(): string
    {
        return 'netscape-html';
    }

    public function name(): string
    {
        return 'Browser bookmarks (HTML export)';
    }

    public function entries(SourceFile $file): iterable
    {
        $start = (string) @file_get_contents($file->path, false, null, 0, 1024);

        if (stripos(ltrim($start, "\xEF\xBB\xBF \t\r\n"), self::DOCTYPE) !== 0) {
            throw new SourceUnreadable("{$file->name} is not a browser bookmarks export (an HTML file starting with ".self::DOCTYPE.').');
        }

        $document = HTMLDocument::createFromFile($file->path, LIBXML_NOERROR, 'UTF-8');

        foreach ($document->querySelectorAll('a[href]') as $link) {
            $url = trim((string) $link->getAttribute('href'));

            if ($url === '') {
                continue;
            }

            yield new SourceEntry($url, [...self::folders($link), ...self::tags((string) $link->getAttribute('tags'))]);
        }
    }

    /**
     * The names of the folders the link sits in, outermost first. A folder is
     * a `<DT>` holding an `<H3>` (its name) and a `<DL>` (its content).
     *
     * @return list<string>
     */
    private static function folders(Element $link): array
    {
        $folders = [];

        for ($list = $link->parentElement; $list !== null; $list = $list->parentElement) {
            if ($list->localName !== 'dl' || $list->parentElement?->localName !== 'dt') {
                continue;
            }

            $heading = $list->parentElement->firstElementChild;

            if ($heading === null || $heading->localName !== 'h3' || array_any(self::BROWSER_FOLDERS, fn (string $attribute) => $heading->hasAttribute($attribute))) {
                continue;
            }

            $name = trim($heading->textContent ?? '');

            if ($name !== '') {
                array_unshift($folders, $name);
            }
        }

        return $folders;
    }

    /**
     * @return list<string>
     */
    private static function tags(string $tags): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $tags)), fn (string $tag) => $tag !== ''));
    }
}
