<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * A PDF served through the faked HTTP client, with pdfinfo and pdftotext
 * faked (ADR-0011), for tests that need a Bookmark with a stored original.
 * Fake the disk with Storage::fake('local') and the Digest yourself.
 */
final class PdfPage
{
    /**
     * Captures the PDF at $url as the acting user (Processing runs
     * synchronously in tests); returns the Bookmark's id.
     */
    public static function capture(string $url, string $title): string
    {
        Http::fake([$url => fn () => Http::response(
            (string) file_get_contents(base_path('tests/Fixtures/pdfs/slower-web-report.pdf')),
            200,
            ['Content-Type' => 'application/pdf'],
        )]);
        Process::fake([
            '*pdfinfo*' => Process::result(output: "Title:           {$title}\nPages:           1\n"),
            '*pdftotext*' => Process::result(output: "{$title}\nA report about {$title}.\f"),
        ]);

        return basename((string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location'));
    }
}
