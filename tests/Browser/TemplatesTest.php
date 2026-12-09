<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\Eventually;

test('an Owner edits a Template, sees the Digest is out of date and Reprocesses it with the new Template', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    DigestAgent::fake([
        [
            'summary' => 'Modern pages are heavy and distracting.',
            'key_points' => ['Page weight is a choice'],
            'suggested_tags' => ['web performance', 'reading', 'web design'],
            'content_type' => 'article',
            'estimated_minutes' => 4,
        ],
        [
            'summary' => 'Heavy pages waste the reader\'s attention.',
            'key_points' => ['Set a weight budget'],
            'suggested_tags' => ['web performance', 'reading', 'web design'],
            'content_type' => 'article',
            'estimated_minutes' => 4,
            'custom_fields' => ['verdict' => 'Worth reading for any web developer.'],
        ],
    ]);

    $this->actingAs(User::factory()->create());

    $page = visit('/bookmarks')
        ->fill('url', 'https://fieldnotes.example/2026/03/slow-web')
        ->press('Capture');
    Eventually::see($page, 'Modern pages are heavy and distracting.')
        ->assertDontSee('Written with an older Template');

    $page = Eventually::see(visit('/settings/templates'), 'Articles Template')
        ->fill('#template-article-instructions', 'Write for a busy web developer.')
        ->click('[data-test="template-article"] button:has-text("Add Custom Field")')
        ->fill('[data-test="template-article"] [aria-label="Custom Field 1 name"]', 'Verdict')
        ->press('Save Articles Template');
    Eventually::see($page, 'Version 2.');

    $page = Eventually::see(visit('/bookmarks'), 'The case for a slower web')
        ->click('The case for a slower web');
    $page = Eventually::see($page, 'Written with an older Template')
        ->press('Reprocess with new Template');
    Eventually::see($page, 'Heavy pages waste the reader\'s attention.')
        ->assertSee('Verdict')
        ->assertSee('Worth reading for any web developer.')
        ->assertDontSee('Written with an older Template')
        ->assertNoJavaScriptErrors();
});
