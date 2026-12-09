<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\ConceptEmbeddings;

test('a Member searches by what they remember and opens the Bookmark at the matching passage', function () {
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
    ConceptEmbeddings::fake(['speed' => ['heavier', 'heavy', 'quicker', 'faster']]);
    $this->actingAs(User::factory()->create());

    visit('/bookmarks')
        ->fill('url', 'https://fieldnotes.example/2026/03/slow-web')
        ->press('Capture')
        ->assertSee('Ready')
        ->navigate('/search')
        ->fill('q', 'websites that load quicker')
        ->press('@search-button')
        ->assertSee('The case for a slower web')
        ->assertSee('Every year the median web page grows heavier.')
        ->click('The case for a slower web')
        ->assertSee('Modern pages are heavy and distracting; lighter pages age better.')
        ->assertNoJavaScriptErrors();
});
