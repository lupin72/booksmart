<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/**
 * Capture and fully process a Bookmark in the Workspace of the acting user,
 * and return the URL of its detail page.
 */
function captureReadyBookmark(string $url, string $title, string $body, string $summary, string $tag): string
{
    Http::fake([$url => fn () => Http::response(
        "<html lang=\"en\"><head><title>{$title}</title></head><body><article><h1>{$title}</h1><p>".str_repeat("{$body} ", 10).'</p></article></body></html>',
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake([[
        'summary' => $summary,
        'key_points' => ["{$summary} point"],
        'suggested_tags' => [$tag, 'shared', 'common'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]]);

    return (string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');
}

test("the Bookmark list and detail never show another Workspace's Bookmarks", function () {
    $other = WorkspaceFixture::create('Mallory');
    test()->actingAs($other->owner);
    $theirs = captureReadyBookmark(
        'https://secret.example/plans',
        'Mallory secret plans',
        'Mallory confidential paragraph about the merger.',
        'Mallory digest summary',
        'mallory-only-tag',
    );
    $other->remember(
        'https://secret.example/plans',
        'Mallory secret plans',
        'Mallory confidential paragraph',
        'Mallory digest summary',
        'mallory-only-tag',
        basename($theirs),
    );

    $ada = User::factory()->create(['name' => 'Ada']);
    $this->actingAs($ada);
    $mine = captureReadyBookmark('https://ada.example/notes', 'Ada notes', 'Ada paragraph about engines and numbers.', 'Ada summary', 'engines');

    expect($this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('bookmarks', 1)
        ->where('bookmarks.0.title', 'Ada notes')
    ))->toHideWorkspace($other);

    expect($this->get($mine)->assertOk())->toHideWorkspace($other);

    expect($this->get($theirs)->assertNotFound())->toHideWorkspace($other);
});

test("capturing a URL another Workspace already has does not reveal that Workspace's Bookmark", function () {
    $other = WorkspaceFixture::create('Mallory');
    test()->actingAs($other->owner);
    $theirs = captureReadyBookmark('https://shared.example/post', 'Mallory title', 'Mallory body text about the subject.', 'Mallory summary', 'mallory-tag');
    $other->remember(basename($theirs), 'Mallory summary', 'mallory-tag');

    $this->actingAs(User::factory()->create());
    $mine = captureReadyBookmark('https://shared.example/post', 'Mallory title', 'Mallory body text about the subject.', 'My summary', 'my-tag');

    expect($mine)->not->toBe($theirs);
    expect($this->get($mine)->assertInertia(fn (Assert $page) => $page->where('digest.summary', 'My summary')))
        ->toHideWorkspace($other);
});

test('a malformed Bookmark id is not found', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('bookmarks.show', 'not-a-uuid'))
        ->assertNotFound();
});
