<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceEntry;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;

/**
 * The data archive X gives a Member ("Download an archive of your data"):
 * its ZIP, or its `data/like.js` or `data/bookmark.js` file uploaded alone.
 *
 * Each of those files is JavaScript assigning a JSON list:
 * `window.YTD.like.part0 = [{"like": {"tweetId": "…", "fullText": "…", "expandedUrl": "…"}}]`
 * and `window.YTD.bookmark.part0 = [{"bookmark": {"tweetId": "…"}}]`; large
 * archives split them into `like-part1.js`… Every liked or bookmarked post
 * is an entry, once, at `https://x.com/i/status/{id}`; the text of a liked
 * post is its Provided Content, so it is read without asking X again.
 */
final readonly class XArchiveSource implements BookmarkSource
{
    private const string FILE_NAMES = '/^(like|bookmark)(-part\d+)?\.js$/';

    public function id(): string
    {
        return 'x-archive';
    }

    public function name(): string
    {
        return 'X data archive (.zip, like.js or bookmark.js)';
    }

    public function entries(SourceFile $file): iterable
    {
        $files = ArchiveFiles::matching($file, self::FILE_NAMES) ?? throw $this->unreadable($file);

        /** @var array<string, ?string> $posts post id => text, when the archive has it */
        $posts = [];

        foreach ($files as $contents) {
            foreach ($this->items($contents) ?? throw $this->unreadable($file) as $post) {
                $id = is_scalar($post['tweetId'] ?? null) ? (string) $post['tweetId'] : '';

                if (preg_match('/^\d{1,20}$/', $id) !== 1) {
                    continue;
                }

                $text = is_string($post['fullText'] ?? null) ? trim(html_entity_decode($post['fullText'], ENT_QUOTES | ENT_HTML5)) : '';
                $posts[$id] = $text !== '' ? $text : ($posts[$id] ?? null);
            }
        }

        foreach ($posts as $id => $text) {
            yield new SourceEntry("https://x.com/i/status/{$id}", providedContent: $text === null ? null : self::embed($text));
        }
    }

    /**
     * The posts of one archive file (the object under each item's one key),
     * or null when it is not a like or bookmark file of an X archive.
     *
     * @return ?list<array<mixed>>
     */
    private function items(string $contents): ?array
    {
        $contents = ltrim($contents, "\xEF\xBB\xBF \t\r\n");

        if (preg_match('/^window\.YTD\.(like|bookmark)\.part\d+\s*=\s*/', $contents, $matches) !== 1) {
            return null;
        }

        $list = json_decode(substr($contents, strlen($matches[0])), true);

        if (! is_array($list)) {
            return null;
        }

        $posts = [];

        foreach ($list as $item) {
            if (is_array($item) && is_array($item[$matches[1]] ?? null)) {
                $posts[] = $item[$matches[1]];
            }
        }

        return $posts;
    }

    /**
     * The post's text in the shape of X's embed HTML, read by Post.
     */
    private static function embed(string $text): string
    {
        return '<blockquote class="twitter-tweet"><p>'.str_replace(["\r\n", "\n"], '<br>', htmlspecialchars($text, ENT_QUOTES | ENT_HTML5)).'</p></blockquote>';
    }

    private function unreadable(SourceFile $file): SourceUnreadable
    {
        return new SourceUnreadable("{$file->name} is not an X data archive (the .zip file X gave you, or its data/like.js or data/bookmark.js file).");
    }
}
