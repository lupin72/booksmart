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
