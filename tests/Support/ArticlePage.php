<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

/**
 * A minimal article page served through the faked HTTP client, for tests
 * that need several Bookmarks with Content of their choosing.
 */
final class ArticlePage
{
    /**
     * Serves the page at $url and Captures it as the acting user (Processing
     * runs synchronously in tests); returns the Bookmark's detail page URL.
     *
     * @param  list<string>  $paragraphs
     */
    public static function capture(string $url, string $title, array $paragraphs): string
    {
        self::serve($url, $title, $paragraphs);

        return (string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');
    }

    /**
     * Paragraphs starting with $opening, long enough for readability to keep
     * them as the article.
     *
     * @return list<string>
     */
    public static function readableParagraphs(string $opening): array
    {
        return [
            $opening.' This paragraph goes on for a while so that the page reads like a real article with enough text in it.',
            'A second paragraph adds more sentences about the same subject, because short pages are dropped as navigation or boilerplate.',
            'A third paragraph closes the article with one more thought, and that is plenty of readable text for the extractor.',
        ];
    }

    /**
     * @param  list<string>  $paragraphs
     */
    public static function serve(string $url, string $title, array $paragraphs): void
    {
        $body = implode('', array_map(fn (string $paragraph) => '<p>'.e($paragraph).'</p>', $paragraphs));

        Http::fake([$url => fn () => Http::response(
            '<!doctype html><html lang="en"><head><title>'.e($title).'</title></head><body><main><article><h1>'.e($title).'</h1>'.$body.'</article></main></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        )]);
    }
}
