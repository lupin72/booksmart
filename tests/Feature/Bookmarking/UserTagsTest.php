<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

const TAGGED_URL = 'https://fieldnotes.example/2026/03/slow-web';

/**
 * @param  list<string>  $tags
 * @return array<string, mixed>
 */
function taggedDigest(array $tags): array
{
    return [
        'summary' => 'Lighter pages respect the reader.',
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => $tags,
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

/**
 * Capture the article in the acting user's Workspace; Enrichment answers with
 * each list of Suggested Tags in turn. Returns the Bookmark id.
 *
 * @param  list<list<string>>  $suggestedTagsPerRun
 */
function captureTagged(array $suggestedTagsPerRun): string
{
    Http::fake([TAGGED_URL => fn () => Http::response(
        (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake(array_map(taggedDigest(...), $suggestedTagsPerRun))->preventStrayPrompts();

    return basename((string) test()->post(route('bookmarks.store'), ['url' => TAGGED_URL])->headers->get('Location'));
}

test('adding or confirming a tag makes it a User Tag, and removing a tag removes it', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureTagged([['web design', 'reading', 'performance']]);

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.tags', ['performance', 'reading', 'web design'])
        ->where('bookmark.userTags', [])
    );

    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => 'web design'])->assertRedirect(route('bookmarks.show', $bookmark));
    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => '  Slow Web '])->assertRedirect(route('bookmarks.show', $bookmark));
    $this->delete(route('bookmarks.tags.destroy', [$bookmark, 'reading']))->assertRedirect(route('bookmarks.show', $bookmark));

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.tags', ['performance', 'slow web', 'web design'])
        ->where('bookmark.userTags', ['slow web', 'web design'])
    );
    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bookmarks.0.tags', ['performance', 'slow web', 'web design'])
    );

    $this->delete(route('bookmarks.tags.destroy', [$bookmark, 'slow web']));

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.tags', ['performance', 'web design'])
        ->where('bookmark.userTags', ['web design'])
    );
});

test('after Reprocess every User Tag is still there and a removed tag does not come back', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureTagged([
        ['web design', 'reading', 'performance'],
        ['web design', 'reading', 'slow web', 'css'],
    ]);
    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => 'web design']);
    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => 'slow web']);
    $this->delete(route('bookmarks.tags.destroy', [$bookmark, 'reading']));

    $this->post(route('bookmarks.reprocess', $bookmark));

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.tags', ['css', 'slow web', 'web design'])
        ->where('bookmark.userTags', ['slow web', 'web design'])
    );
});

test('a blank tag is refused', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureTagged([['reading']]);

    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => '   '])->assertSessionHasErrors('tag');
    $this->post(route('bookmarks.tags.store', $bookmark), ['tag' => str_repeat('a', 65)])->assertSessionHasErrors('tag');
});

test("another Workspace's Bookmark tags cannot be changed", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = captureTagged([['mallory-tag']]);
    $other->remember($theirs, 'mallory-tag');

    $this->actingAs(User::factory()->create());

    expect($this->post(route('bookmarks.tags.store', $theirs), ['tag' => 'mine'])->assertNotFound())->toHideWorkspace($other);
    expect($this->delete(route('bookmarks.tags.destroy', [$theirs, 'mallory-tag']))->assertNotFound())->toHideWorkspace($other);

    $this->actingAs($other->owner)->get(route('bookmarks.show', $theirs))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.tags', ['mallory-tag'])
    );
});
