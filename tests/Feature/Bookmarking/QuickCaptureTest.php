<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // No queue worker: Processing waits in the queue, so we see what Capture alone does.
    config(['queue.default' => 'database']);

    Http::fake(['example.com/*' => Http::response('<html><body>page</body></html>', 200, ['Content-Type' => 'text/html'])]);
});

/**
 * The address the Member's bookmarklet opens for a page (it runs on that
 * page, so the browser reports the request as cross-site).
 */
function bookmarkletAddress(string $pageUrl): string
{
    $bookmarklet = (string) test()->get('/settings/quick-capture')->inertiaProps('bookmarklet');
    preg_match("~location\\.href='([^']+)'~", $bookmarklet, $match);

    return $match[1].urlencode($pageUrl);
}

test('the bookmarklet Captures the page it is clicked on and confirms it', function () {
    $this->actingAs(User::factory()->create());

    $response = $this->withHeader('Sec-Fetch-Site', 'cross-site')->get(bookmarkletAddress('https://example.com/articles/hello'));

    $response->assertRedirect();

    $this->get($response->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/show')
            ->where('bookmark.url', 'https://example.com/articles/hello')
            ->where('status', 'captured')
        );
});

test('a Member who is not signed in signs in first and the Capture then completes', function () {
    $user = User::factory()->create();
    $capture = '/capture?url='.urlencode('https://example.com/articles/hello');

    $this->get($capture)->assertRedirect(route('login'));

    $signedIn = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $signedIn->assertRedirect(url($capture));

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));

    $this->get($this->withHeader('Sec-Fetch-Site', 'same-origin')->get($capture)->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/show')
            ->where('bookmark.url', 'https://example.com/articles/hello')
            ->where('status', 'captured')
        );
});

test('a share without any web address sends the Member to the Bookmarks page with a clear message', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/capture?'.http_build_query(['title' => 'Hello', 'text' => 'no link here']))
        ->assertRedirect(route('bookmarks.index'))
        ->assertSessionHasErrors(['url' => 'Enter a web address starting with http:// or https://.']);

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));
});

test('a Member is offered a bookmarklet that opens Quick Capture with the current page', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings/quick-capture')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/quick-capture')
        );

    expect(bookmarkletAddress('https://example.com/a'))->toStartWith(url('/capture').'?')->toEndWith('&url='.urlencode('https://example.com/a'));
});

test('another site cannot make a signed-in Member Capture: the Member confirms first', function (?string $fetchSite) {
    $this->actingAs(User::factory()->create());

    $request = $fetchSite === null ? $this : $this->withHeader('Sec-Fetch-Site', $fetchSite);
    $request->get('/capture?url='.urlencode('https://example.com/articles/planted'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/confirm-capture')
            ->where('url', 'https://example.com/articles/planted')
            ->has('workspace')
        );

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));

    $this->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/planted'])->assertRedirect();
    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 1));
})->with([
    'a link on another site' => ['cross-site'],
    'a sibling subdomain' => ['same-site'],
    'a browser that sends no fetch metadata' => [null],
]);

test("another Member's bookmarklet address does not skip the confirmation", function () {
    $this->actingAs(User::factory()->create());
    $othersBookmarklet = bookmarkletAddress('https://example.com/articles/planted');

    $this->actingAs(User::factory()->create())
        ->withHeader('Sec-Fetch-Site', 'cross-site')
        ->get($othersBookmarklet)
        ->assertInertia(fn (Assert $page) => $page->component('bookmarks/confirm-capture'));
});

test('a link shared from the phone share sheet (no initiating site) is Captured straight away', function () {
    $this->actingAs(User::factory()->create());

    $this->withHeader('Sec-Fetch-Site', 'none')
        ->get('/capture?'.http_build_query(['text' => 'Look https://example.com/posts/7']))
        ->assertRedirect();

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 1));
});

test('the app is an installable PWA whose manifest declares the share target', function () {
    config(['app.name' => 'Booksmart']);

    $this->get('/login')->assertSee('<link rel="manifest" href="/manifest.webmanifest">', escape: false);

    $manifest = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json');

    expect($manifest->json())
        ->name->toBe('Booksmart')
        ->start_url->toBe('/bookmarks')
        ->display->toBe('standalone')
        ->share_target->toBe([
            'action' => '/capture',
            'method' => 'GET',
            'params' => ['title' => 'title', 'text' => 'text', 'url' => 'url'],
        ]);

    expect(collect($manifest->json('icons'))->pluck('sizes')->all())->toContain('192x192', '512x512');

    foreach ($manifest->json('icons') as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
});

test('a link shared to the installed app is Captured, also when it comes inside the text', function (array $shared) {
    $this->actingAs(User::factory()->create());

    // The share sheet opens the app with no initiating site.
    $response = $this->withHeader('Sec-Fetch-Site', 'none')->get('/capture?'.http_build_query($shared));

    $this->get($response->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/show')
            ->where('bookmark.url', 'https://example.com/posts/42')
            ->where('status', 'captured')
        );
})->with([
    'URL inside the text' => [['title' => 'A post', 'text' => 'Look at this https://example.com/posts/42 so good']],
    'URL as the text, empty url field' => [['url' => '', 'text' => 'https://example.com/posts/42']],
    'url field wins over the text' => [['url' => 'https://example.com/posts/42', 'text' => 'see https://example.com/other']],
]);
