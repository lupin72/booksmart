<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['queue.default' => 'database']);

    Http::fake(['example.com/*' => Http::response('<html><head><title>Hello</title></head><body>page</body></html>', 200, ['Content-Type' => 'text/html'])]);
});

test('a Member finds the bookmarklet and a shared link is Captured with a confirmation', function () {
    $this->actingAs(User::factory()->create());

    $page = visit('/settings/quick-capture')
        ->assertSee('Save to Booksmart')
        ->assertAttributeContains('a[draggable="true"]', 'href', 'javascript:')
        ->assertNoJavaScriptErrors();

    $page->navigate('/capture?text='.urlencode('Look at this https://example.com/posts/42'))
        ->assertSee('Saved to Booksmart')
        ->assertSee('https://example.com/posts/42')
        ->assertNoJavaScriptErrors();
});

test('a share without a web address explains why nothing was Captured', function () {
    $this->actingAs(User::factory()->create());

    visit('/capture?text=nothing+to+see')
        ->assertSee('Enter a web address starting with http:// or https://.')
        ->assertSee('No Bookmarks yet.')
        ->assertNoJavaScriptErrors();
});
