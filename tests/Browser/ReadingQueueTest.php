<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ConceptEmbeddings;

test('a Member keeps a reading queue: favourite, filters, a Note and read state', function () {
    Http::fake(['https://queue.example/*' => fn (Request $request) => Http::response(
        '<html lang="en"><head><title>'.basename($request->url()).' page</title></head><body><article><h1>'.basename($request->url()).' page</h1><p>'
            .str_repeat('A paragraph about '.basename($request->url()).' worth keeping. ', 12).'</p></article></body></html>',
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    $digest = fn (string $summary) => [
        'summary' => $summary,
        'key_points' => ['A point'],
        'suggested_tags' => ['reading'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ];
    DigestAgent::fake([$digest('Gardens summary.'), $digest('Bridges summary.')]);
    ConceptEmbeddings::fake(['building' => ['bridges']]);

    $this->actingAs(User::factory()->create());

    $page = visit('/bookmarks')
        ->fill('url', 'https://queue.example/gardens')
        ->press('Capture')
        ->assertSee('Gardens summary.');

    $page->navigate('/bookmarks')
        ->fill('url', 'https://queue.example/bridges')
        ->press('Capture')
        ->assertSee('Bridges summary.')
        ->navigate('/bookmarks')
        ->assertSee('gardens page')
        ->assertSee('bridges page')
        ->click('li:has-text("gardens page") [aria-label="Mark as favourite"]')
        ->assertPresent('li:has-text("gardens page") [aria-label="Remove from favourites"]')
        ->check('filter-favourite')
        ->assertSee('gardens page')
        ->assertDontSee('bridges page')
        ->click('gardens page')
        ->assertSee('Gardens summary.')
        ->fill('note', 'Ask the team about the hedge layout.')
        ->press('Save note')
        ->assertSee('Clear note')
        ->navigate('/search?q=hedge')
        ->assertSee('gardens page')
        ->check('filter-favourite')
        ->assertSee('gardens page')
        ->navigate('/search?q=hedge&read=read')
        ->assertDontSee('gardens page')
        ->navigate('/search?q=hedge')
        ->click('gardens page')
        ->assertSee('Gardens summary.')
        ->click('[aria-label="Mark as read"]')
        ->assertPresent('[aria-label="Mark as unread"]')
        ->navigate('/bookmarks?read=unread')
        ->assertSee('bridges page')
        ->assertDontSee('gardens page')
        ->assertNoJavaScriptErrors();

    $page->navigate('/bookmarks?favourite=1&read=read')
        ->assertSee('gardens page')
        ->assertDontSee('bridges page')
        ->click('gardens page')
        ->assertSee('Gardens summary.')
        ->assertValue('note', 'Ask the team about the hedge layout.')
        ->press('Clear note')
        ->assertMissing('button:has-text("Clear note")')
        ->assertValue('note', '')
        ->assertNoJavaScriptErrors();
});
