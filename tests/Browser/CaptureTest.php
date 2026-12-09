<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;

test('a Member captures an article from the Bookmarks page and reads its Digest', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    DigestAgent::fake([[
        'summary' => 'Modern pages are heavy and distracting; lighter pages age better.',
        'key_points' => ['Page weight is a choice', 'Attention is the real cost'],
        'suggested_tags' => ['web performance', 'web design', 'reading'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ]]);

    $this->actingAs(User::factory()->create());

    visit('/bookmarks')
        ->assertSee('No Bookmarks yet.')
        ->fill('url', 'https://fieldnotes.example/2026/03/slow-web')
        ->press('Capture')
        ->assertSee('The case for a slower web')
        ->assertSee('Ready')
        ->assertSee('Modern pages are heavy and distracting; lighter pages age better.')
        ->assertSee('Page weight is a choice')
        ->assertSee('web performance')
        ->assertNoJavaScriptErrors()
        ->navigate('/bookmarks')
        ->assertSee('The case for a slower web')
        ->assertNoJavaScriptErrors();
});
