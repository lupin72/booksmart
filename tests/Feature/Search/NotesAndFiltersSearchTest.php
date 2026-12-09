<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ArticlePage;
use Tests\Support\ConceptEmbeddings;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    DigestAgent::fake(fn () => [
        'summary' => 'Notes from a page the Member saved.',
        'key_points' => ['One point'],
        'suggested_tags' => ['saved'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);

    ConceptEmbeddings::fake([
        'speed' => ['faster', 'page weight', 'load time'],
        'bread' => ['sourdough', 'loaf', 'flour'],
    ]);
});

/**
 * @return list<string> paragraphs of an article page around the sentence
 */
function pageText(string $sentence): array
{
    return [
        'This page was saved because it seemed worth reading again later on.',
        $sentence,
        'The rest of the article goes on at some length about the details, with examples and a short conclusion.',
    ];
}

/**
 * @return list<string> titles of the results, best first
 */
function searchTitles(array $query): array
{
    $titles = [];

    test()->get(route('search', $query))->assertInertia(function (Assert $page) use (&$titles) {
        /** @var list<array{title: ?string}> $results */
        $results = $page->toArray()['props']['results'];
        $titles = array_column($results, 'title');
    });

    return $titles;
}

/**
 * Two Bookmarks. Nothing in the slow-web page speaks of a known concept, so
 * by meaning it is close to any query about something else; the sourdough
 * page speaks of bread, so only a word match (e.g. in a Note) finds it for
 * a query about anything else. Returns the sourdough Bookmark id.
 */
function captureSlowWebAndSourdough(): string
{
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', pageText('Pages grow heavier every year.'));

    return basename(ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', pageText('Flour, water, salt and a starter.')));
}

test('Search finds a Bookmark by the words of its Note, and forgets them when the Note changes', function () {
    $this->actingAs(User::factory()->create());
    $sourdough = captureSlowWebAndSourdough();

    expect(searchTitles(['q' => 'Giulia']))->not->toContain('Baking your first sourdough');

    $this->put(route('bookmarks.note.update', $sourdough), ['note' => 'Giulia recommended it for the Tuesday bake.']);

    expect(searchTitles(['q' => 'Giulia']))->toContain('Baking your first sourdough');

    $this->put(route('bookmarks.note.update', $sourdough), ['note' => 'Bartholomew found it too sour.']);

    expect(searchTitles(['q' => 'Giulia']))->not->toContain('Baking your first sourdough')
        ->and(searchTitles(['q' => 'Bartholomew']))->toContain('Baking your first sourdough');
});

test('the Note stays searchable after Reprocess', function () {
    $this->actingAs(User::factory()->create());
    $sourdough = captureSlowWebAndSourdough();
    $this->put(route('bookmarks.note.update', $sourdough), ['note' => 'Giulia recommended it.']);

    $this->post(route('bookmarks.reprocess', $sourdough));

    expect(searchTitles(['q' => 'Giulia']))->toContain('Baking your first sourdough');
});

test('a Note written while the Bookmark is still being processed is searchable once it is Ready', function () {
    config(['queue.default' => 'database']);
    $this->actingAs(User::factory()->create());
    $sourdough = captureSlowWebAndSourdough();
    $this->put(route('bookmarks.note.update', $sourdough), ['note' => 'Giulia recommended it.']);

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    expect(searchTitles(['q' => 'Giulia']))->toContain('Baking your first sourdough');
});

test('Search results can be narrowed with the list filters', function () {
    $this->actingAs(User::factory()->create());
    $slowWeb = basename(ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', pageText('Measured with the Zettelkasten harness.')));
    $sourdough = basename(ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', pageText('Logged in the Zettelkasten of the bakery.')));
    $this->put(route('bookmarks.favourite.store', $sourdough));
    $this->put(route('bookmarks.read.store', $slowWeb));

    expect(searchTitles(['q' => 'Zettelkasten']))->toHaveCount(2)
        ->and(searchTitles(['q' => 'Zettelkasten', 'favourite' => '1']))->toBe(['Baking your first sourdough'])
        ->and(searchTitles(['q' => 'Zettelkasten', 'read' => 'read']))->toBe(['The case for a slower web'])
        ->and(searchTitles(['q' => 'Zettelkasten', 'read' => 'unread', 'tag' => 'saved', 'state' => 'ready', 'type' => 'article']))->toBe(['Baking your first sourdough'])
        ->and(searchTitles(['q' => 'Zettelkasten', 'favourite' => '1', 'read' => 'read']))->toBe([]);

    $this->get(route('search', ['q' => 'Zettelkasten', 'favourite' => '1']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.favourite', true)
        ->where('filterChoices.tags', ['saved'])
    );
});

test("another Workspace's Notes are never searched", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = basename(ArticlePage::capture('https://mallory.example/plans', 'Mallory plans', pageText('Plans for the quarter.')));
    $this->put(route('bookmarks.note.update', $theirs), ['note' => 'Quokkaplan for the merger.']);
    $other->remember($theirs, 'Mallory plans', 'Quokkaplan for the merger.');

    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://ada.example/notes', 'Ada notes', pageText('Engines and numbers.'));

    expect($this->get(route('search', ['q' => 'Quokkaplan']))->assertInertia(fn (Assert $page) => $page
        ->where('results.0.title', 'Ada notes')
        ->has('results', 1)
    ))->toHideWorkspace($other);
});
