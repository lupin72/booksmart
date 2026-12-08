<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<string>  $tags
 * @return array<string, mixed>
 */
function browserDigest(string $summary, array $tags): array
{
    return [
        'summary' => $summary,
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => $tags,
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

test('a Member corrects the tags, Reprocesses the Bookmark and the corrections survive', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    DigestAgent::fake([
        browserDigest('Modern pages are heavy and distracting.', ['web performance', 'reading', 'web design']),
        browserDigest('A fresh look at lighter pages.', ['web performance', 'reading', 'minimalism']),
    ]);

    $this->actingAs(User::factory()->create());

    $page = visit('/bookmarks')
        ->fill('url', 'https://fieldnotes.example/2026/03/slow-web')
        ->press('Capture')
        ->assertSee('Modern pages are heavy and distracting.')
        ->assertSee('web performance')
        ->click('[aria-label="Confirm tag web performance"]')
        ->assertMissing('[aria-label="Confirm tag web performance"]')
        ->click('[aria-label="Remove tag reading"]')
        ->assertMissing('[aria-label="Remove tag reading"]')
        ->fill('tag', 'Slow Web')
        ->press('Add tag')
        ->assertSee('slow web');

    $page->press('Reprocess')
        ->assertSee('A fresh look at lighter pages.')
        ->assertSee('web performance')
        ->assertSee('slow web')
        ->assertSee('minimalism')
        ->assertMissing('[aria-label="Remove tag reading"]')
        ->assertMissing('[aria-label="Confirm tag web performance"]')
        ->assertMissing('[aria-label="Confirm tag slow web"]')
        ->assertNoJavaScriptErrors();
});
