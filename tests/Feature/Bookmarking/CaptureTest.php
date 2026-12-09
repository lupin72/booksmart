<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    // No queue worker: Processing waits in the queue, so we see what Capture alone does.
    config(['queue.default' => 'database']);

    Http::fake(['example.com/*' => Http::response('<html><body>page</body></html>', 200, ['Content-Type' => 'text/html'])]);
});

test('capturing a URL returns immediately and shows the Bookmark as Pending', function () {
    $this->actingAs(User::factory()->create());

    $response = $this->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello']);

    $response->assertRedirect()->assertSessionHasNoErrors();

    $this->get($response->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/show')
            ->where('bookmark.url', 'https://example.com/articles/hello')
            ->where('bookmark.processing.state', 'pending')
        );

    $this->get(route('bookmarks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookmarks/index')
            ->has('bookmarks', 1)
            ->where('bookmarks.0.url', 'https://example.com/articles/hello')
            ->where('bookmarks.0.processing.state', 'pending')
        );
});

test('capturing a URL already in the Workspace shows the existing Bookmark and creates none', function (string $again) {
    $this->actingAs(User::factory()->create());

    $first = $this->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello?id=7']);
    $second = $this->post(route('bookmarks.store'), ['url' => $again]);

    $second->assertRedirect($first->headers->get('Location'))->assertSessionHas('status', 'already-captured');

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 1));
})->with([
    'same URL' => ['https://example.com/articles/hello?id=7'],
    'tracking parameters' => ['https://example.com/articles/hello?utm_source=newsletter&id=7&fbclid=abc'],
    'fragment and case' => ['HTTPS://EXAMPLE.com/articles/hello?id=7#comments'],
]);

test('Capture makes no network request, even for a URL that redirects', function () {
    Http::fake(['short.example/*' => Http::response('', 301, ['Location' => 'https://example.com/articles/hello'])]);
    $this->actingAs(User::factory()->create());

    $this->post(route('bookmarks.store'), ['url' => 'https://short.example/abc'])->assertRedirect();

    Http::assertNothingSent();
});

test('Extraction follows redirects: the Bookmark takes the Canonical URL of the page it leads to', function () {
    Http::fake(['short.example/*' => Http::response('', 301, ['Location' => 'https://example.com/articles/hello'])]);
    $this->actingAs(User::factory()->create());

    $short = $this->post(route('bookmarks.store'), ['url' => 'https://short.example/abc'])->headers->get('Location');
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $this->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello'])
        ->assertRedirect($short)
        ->assertSessionHas('status', 'already-captured');
});

test('a URL that redirects to a page already in the Workspace Fails at Extraction, naming the saved Bookmark', function () {
    Http::fake(['short.example/*' => Http::response('', 301, ['Location' => 'https://example.com/articles/hello?utm_source=x'])]);
    $this->actingAs(User::factory()->create());

    $first = $this->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello'])->headers->get('Location');
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $short = $this->post(route('bookmarks.store'), ['url' => 'https://short.example/abc'])->headers->get('Location');
    expect($short)->not->toBe($first);
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $this->get($short)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'This address leads to a page already saved in this Workspace: https://example.com/articles/hello')
    );
});

test('the same URL is captured separately in another Workspace', function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner)->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello']);

    $this->actingAs(User::factory()->create())
        ->post(route('bookmarks.store'), ['url' => 'https://example.com/articles/hello'])
        ->assertSessionMissing('status');

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('bookmarks', 1)
        ->where('bookmarks.0.processing.state', 'pending')
    );
});

test('malformed and non-HTTP(S) URLs are rejected with a validation message', function (string $url) {
    $this->actingAs(User::factory()->create());

    $this->from(route('bookmarks.index'))
        ->post(route('bookmarks.store'), ['url' => $url])
        ->assertRedirect(route('bookmarks.index'))
        ->assertSessionHasErrors('url');

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));
})->with([
    'empty' => [''],
    'not a URL' => ['not a url'],
    'ftp' => ['ftp://example.com/file.txt'],
    'javascript' => ['javascript:alert(1)'],
    'file' => ['file:///etc/passwd'],
    'no host' => ['https:///nothing'],
]);

test('guests cannot capture', function () {
    $this->post(route('bookmarks.store'), ['url' => 'https://example.com/'])->assertRedirect(route('login'));
});
