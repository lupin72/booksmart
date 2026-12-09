<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Events\ReadyBookmark;

/**
 * One Bookmark as an Obsidian note: YAML frontmatter (properties) with the
 * URL, title, tags, Content Type, dates and Custom Fields, then the Digest
 * and the Note.
 */
final class MarkdownNote
{
    public static function render(string $bookmarkId, ReadyBookmark $bookmark): string
    {
        return self::frontmatter($bookmarkId, $bookmark)."\n".self::body($bookmark);
    }

    private static function frontmatter(string $bookmarkId, ReadyBookmark $bookmark): string
    {
        $properties = array_filter([
            'title' => $bookmark->title,
            'url' => $bookmark->url,
            'type' => $bookmark->contentType->value,
            'tags' => ObsidianTags::from($bookmark->tags),
            'captured' => $bookmark->capturedAt->format('Y-m-d'),
            'published' => $bookmark->publishedAt?->format('Y-m-d'),
            'author' => $bookmark->author,
            'language' => $bookmark->language,
            'reading_minutes' => $bookmark->estimatedMinutes,
            'booksmart_id' => $bookmarkId,
        ], fn (mixed $value) => $value !== null);

        foreach ($bookmark->customFields as $field) {
            $properties[$field['name']] ??= $field['value'];
        }

        $lines = ['---'];

        foreach ($properties as $key => $value) {
            if (is_array($value)) {
                $lines[] = self::key($key).':'.($value === [] ? ' []' : '');

                foreach ($value as $item) {
                    $lines[] = '  - '.self::scalar($item);
                }

                continue;
            }

            $lines[] = self::key($key).': '.(in_array($key, ['captured', 'published'], true) || is_int($value) ? (string) $value : self::scalar($value));
        }

        $lines[] = '---';

        return implode("\n", $lines)."\n";
    }

    private static function body(ReadyBookmark $bookmark): string
    {
        $sections = ['# '.self::oneLine($bookmark->title)];

        if ($bookmark->summary !== null) {
            $sections[] = $bookmark->summary;
        }

        if ($bookmark->keyPoints !== []) {
            $sections[] = "## Key points\n\n".implode("\n", array_map(fn (string $point) => '- '.self::oneLine($point), $bookmark->keyPoints));
        }

        if ($bookmark->note !== null) {
            $sections[] = "## Note\n\n".$bookmark->note;
        }

        $sections[] = '[Original]('.str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $bookmark->url).')';

        return implode("\n\n", $sections)."\n";
    }

    /**
     * Property names are plain when they are simple words, quoted otherwise.
     */
    private static function key(string $key): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) === 1 ? $key : self::scalar($key);
    }

    /**
     * A double-quoted YAML string (a JSON string is one).
     */
    private static function scalar(string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
