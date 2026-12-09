<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\ApiTokens;

beforeEach(function () {
    config(['booksmart.processing.backoff' => [0]]);
});

/**
 * @return array<string, mixed>
 */
function apiDigest(): array
{
    return [
        'summary' => 'A page captured through the API.',
        'key_points' => ['It was captured through the API'],
        'suggested_tags' => ['api'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ];
}

function renderedPage(string $title, string $paragraph, string $extra = ''): string
{
    return "<!DOCTYPE html><html lang=\"en\"><head><title>{$title}</title>{$extra}</head><body>"
        ."<nav>Home · Subscribe to our newsletter</nav><article><h1>{$title}</h1>"
        .str_repeat("<p>{$paragraph}</p>", 6)
        .'</article><footer>All rights reserved</footer></body></html>';
}

test('API Capture with only a URL behaves like the form: Bookmark captured, processed to Ready', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        renderedPage('Field notes on rivers', 'Rivers carve valleys slowly over thousands of years and carry silt to the sea.'),
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake([apiDigest()]);
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);

    $response = ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => 'https://fieldnotes.example/rivers?utm_source=x'])
        ->assertCreated()
        ->assertJsonPath('data.url', 'https://fieldnotes.example/rivers?utm_source=x')
        ->assertJsonPath('data.alreadyCaptured', false);

    ApiTokens::client($token)->getJson('/api/v1/bookmarks/'.$response->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.processing.state', 'ready')
        ->assertJsonPath('data.title', 'Field notes on rivers')
        ->assertJsonPath('data.digest.summary', 'A page captured through the API.');

    ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => 'https://fieldnotes.example/rivers'])
        ->assertOk()
        ->assertJsonPath('data.id', $response->json('data.id'))
        ->assertJsonPath('data.alreadyCaptured', true);
});

test('API Capture refuses URLs the form refuses, with field errors', function (mixed $url) {
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture']);

    ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => $url])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'fields' => ['url']]]);
})->with([
    'missing' => [null],
    'not a URL' => ['not a url'],
    'javascript' => ['javascript:alert(1)'],
    'ftp' => ['ftp://example.com/file.txt'],
]);

test('API Capture with Provided Content never fetches the page and extracts the readable text from it', function () {
    Http::fake();
    Http::preventStrayRequests();
    DigestAgent::fake([apiDigest()]);
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);

    $html = renderedPage(
        'Members-only essay on tides',
        'Tides follow the moon, and harbours plan their days around them.',
        '<script>window.stealCookies()</script><style>body{}</style>',
    );

    $id = ApiTokens::client($token)->postJson('/api/v1/bookmarks', [
        'url' => 'https://paywalled.example/essays/tides',
        'provided_content' => $html,
    ])->assertCreated()->json('data.id');

    Http::assertNothingSent();

    ApiTokens::client($token)->getJson("/api/v1/bookmarks/{$id}")
        ->assertOk()
        ->assertJsonPath('data.processing.state', 'ready')
        ->assertJsonPath('data.title', 'Members-only essay on tides')
        ->assertJsonPath('data.content', fn (string $content) => str_contains($content, 'Tides follow the moon, and harbours plan their days around them.')
            && ! str_contains($content, 'stealCookies')
            && ! str_contains($content, '<p>')
            && ! str_contains($content, 'Subscribe to our newsletter'));
});

test('Provided Content goes through the same checks as fetched Content', function () {
    Http::preventStrayRequests();
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);

    $id = ApiTokens::client($token)->postJson('/api/v1/bookmarks', [
        'url' => 'https://empty.example/page',
        'provided_content' => '<html><body><nav>Menu</nav></body></html>',
    ])->assertCreated()->json('data.id');

    ApiTokens::client($token)->getJson("/api/v1/bookmarks/{$id}")
        ->assertJsonPath('data.processing.state', 'failed')
        ->assertJsonPath('data.processing.failedStep', 'extracting')
        ->assertJsonPath('data.processing.failureReason', 'No readable text was found on the page.');
});

test('Provided Content larger than the fetch size limit is refused and nothing is captured', function () {
    config(['booksmart.fetch.max_bytes' => 2048]);
    Http::preventStrayRequests();
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);

    ApiTokens::client($token)->postJson('/api/v1/bookmarks', [
        'url' => 'https://big.example/page',
        'provided_content' => renderedPage('Big', str_repeat('é', 1100)),
    ])
        ->assertStatus(413)
        ->assertExactJson(['error' => ['code' => 'too_large', 'message' => 'The Provided Content is larger than 2048 bytes.']]);

    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertJsonCount(0, 'data');
});

test('Provided Content for a URL already in the Workspace returns the existing Bookmark', function () {
    Http::preventStrayRequests();
    DigestAgent::fake([apiDigest()]);
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture']);
    $page = renderedPage('Twice', 'The same page captured twice by the extension keeps one Bookmark only.');

    $first = ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => 'https://twice.example/a', 'provided_content' => $page]);

    ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => 'https://twice.example/a#top', 'provided_content' => $page])
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('data.alreadyCaptured', true);

    Http::assertNothingSent();
});

test('Reprocess of a Bookmark captured with Provided Content extracts it again without fetching', function () {
    Http::preventStrayRequests();
    DigestAgent::fake([apiDigest(), apiDigest()]);
    $member = User::factory()->create();
    $token = ApiTokens::for($member, ['bookmarks:capture']);

    $id = ApiTokens::client($token)->postJson('/api/v1/bookmarks', [
        'url' => 'https://paywalled.example/again',
        'provided_content' => renderedPage('Kept for Reprocess', 'This text only exists in the Provided Content the extension sent us.'),
    ])->json('data.id');

    $this->actingAs($member)->post(route('bookmarks.reprocess', $id))->assertRedirect();

    $this->get(route('bookmarks.show', $id))->assertInertia(fn ($page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', fn (string $content) => str_contains($content, 'only exists in the Provided Content'))
    );
});
