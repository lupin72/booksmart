<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceEntry;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;

/**
 * A text file starting with "# url list", then one entry per line:
 * a URL, its tags as "#tag" words, and "read" when it was read.
 */
final readonly class UrlListSource implements BookmarkSource
{
    public function id(): string
    {
        return 'url-list';
    }

    public function name(): string
    {
        return 'URL list (fixture)';
    }

    public function entries(SourceFile $file): iterable
    {
        $lines = file($file->path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false || trim($lines[0] ?? '') !== '# url list') {
            throw new SourceUnreadable("{$file->name} is not a URL list.");
        }

        foreach (array_slice($lines, 1) as $line) {
            $words = preg_split('/\s+/', trim($line)) ?: [];
            $url = array_shift($words);

            if ($url === null || $url === '') {
                continue;
            }

            $tags = array_values(array_map(fn (string $word) => substr($word, 1), array_filter($words, fn (string $word) => str_starts_with($word, '#'))));

            yield new SourceEntry($url, $tags, in_array('read', $words, true) ? true : null);
        }
    }
}
