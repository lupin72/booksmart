<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/**
 * Capture an article in the acting user's Workspace and process it to Ready.
 * Returns the Bookmark id.
 */
function captureQueued(string $url, string $title): string
{
    Http::fake([$url => fn () => Http::response(
        "<html lang=\"en\"><head><title>{$title}</title></head><body><article><h1>{$title}</h1><p>".str_repeat("{$title} is a paragraph worth reading. ", 10).'</p></article></body></html>',
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake([[
        'summary' => "{$title} summary",
        'key_points' => ["{$title} point"],
        'suggested_tags' => ['reading'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]]);

    return basename((string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location'));
}

test('a Member marks a Bookmark as favourite and read, and undoes both', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureQueued('https://queue.example/one', 'Queue one');

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.favourite', false)
        ->where('bookmark.read', false)
    );

    $this->from(route('bookmarks.index'))
        ->put(route('bookmarks.favourite.store', $bookmark))
        ->assertRedirect(route('bookmarks.index'));
    $this->from(route('bookmarks.show', $bookmark))
        ->put(route('bookmarks.read.store', $bookmark))
        ->assertRedirect(route('bookmarks.show', $bookmark));

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bookmarks.0.favourite', true)
        ->where('bookmarks.0.read', true)
    );
    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.favourite', true)
        ->where('bookmark.read', true)
    );

    $this->delete(route('bookmarks.favourite.destroy', $bookmark));
    $this->delete(route('bookmarks.read.destroy', $bookmark));

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bookmarks.0.favourite', false)
        ->where('bookmarks.0.read', false)
    );
});

test('Reprocess keeps the favourite and read marks', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureQueued('https://queue.example/kept', 'Queue kept');
    $this->put(route('bookmarks.favourite.store', $bookmark));
    $this->put(route('bookmarks.read.store', $bookmark));

    DigestAgent::fake([[
        'summary' => 'Again',
        'key_points' => ['Again'],
        'suggested_tags' => ['reading'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]]);
    $this->post(route('bookmarks.reprocess', $bookmark));

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.favourite', true)
        ->where('bookmark.read', true)
    );
});

test("another Workspace's Bookmark cannot be marked favourite or read", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = captureQueued('https://mallory.example/secret', 'Mallory secret');
    $other->remember($theirs, 'Mallory secret');

    $this->actingAs(User::factory()->create());

    expect($this->put(route('bookmarks.favourite.store', $theirs))->assertNotFound())->toHideWorkspace($other);
    expect($this->delete(route('bookmarks.favourite.destroy', $theirs))->assertNotFound())->toHideWorkspace($other);
    expect($this->put(route('bookmarks.read.store', $theirs))->assertNotFound())->toHideWorkspace($other);
    expect($this->delete(route('bookmarks.read.destroy', $theirs))->assertNotFound())->toHideWorkspace($other);

    $this->actingAs($other->owner)->get(route('bookmarks.show', $theirs))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.favourite', false)
        ->where('bookmark.read', false)
    );
});

test('a Member adds, edits and clears a Note on the detail page', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureQueued('https://queue.example/noted', 'Queue noted');

    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.note', null)
    );

    $this->from(route('bookmarks.show', $bookmark))
        ->put(route('bookmarks.note.update', $bookmark), ['note' => "  Read before the design review.\nCompare with the old page.  "])
        ->assertRedirect(route('bookmarks.show', $bookmark));
    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.note', "Read before the design review.\nCompare with the old page.")
    );

    $this->put(route('bookmarks.note.update', $bookmark), ['note' => 'Discussed on Monday.']);
    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.note', 'Discussed on Monday.')
    );

    $this->put(route('bookmarks.note.update', $bookmark), ['note' => '   ']);
    $this->get(route('bookmarks.show', $bookmark))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.note', null)
    );
});

test('a Note too long is refused', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureQueued('https://queue.example/long-note', 'Queue long note');

    $this->put(route('bookmarks.note.update', $bookmark), ['note' => str_repeat('a', 20001)])
        ->assertSessionHasErrors('note');
});

test('listeners learn that a Note changed, so it can be indexed and exported', function () {
    $this->actingAs(User::factory()->create());
    $bookmark = captureQueued('https://queue.example/event', 'Queue event');
    Event::fake([BookmarkNoteEdited::class]);

    $this->put(route('bookmarks.note.update', $bookmark), ['note' => 'Mine']);

    Event::assertDispatched(BookmarkNoteEdited::class, fn (BookmarkNoteEdited $event) => $event->bookmarkId === $bookmark);
});

test("another Workspace's Note can neither be read nor changed", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = captureQueued('https://mallory.example/noted', 'Mallory noted');
    $this->put(route('bookmarks.note.update', $theirs), ['note' => 'Mallory private note']);
    $other->remember($theirs, 'Mallory private note');

    $this->actingAs(User::factory()->create());
    captureQueued('https://ada.example/noted', 'Ada noted');

    expect($this->put(route('bookmarks.note.update', $theirs), ['note' => 'overwritten'])->assertNotFound())->toHideWorkspace($other);
    expect($this->get(route('bookmarks.index'))->assertOk())->toHideWorkspace($other);

    $this->actingAs($other->owner)->get(route('bookmarks.show', $theirs))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.note', 'Mallory private note')
    );
});
