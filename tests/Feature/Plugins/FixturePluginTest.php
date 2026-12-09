<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Booksmart\Plugins\Fixture\ReceivedEvents;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\ArticlePage;

/*
| The fixture Plugin (packages/plugin-fixture, installed as a Composer path
| repository) implements every extension point of booksmart/contracts and
| nothing else. These tests drive it through Capture, Processing, Import and
| the Plugins settings page only.
*/

const FIXTURE_URL = 'https://fixture.example/notes';

function serveFixturePage(string $text = 'Notes from the fixture site.'): void
{
    Http::fake([FIXTURE_URL => fn () => Http::response("<p>{$text}</p>", 200, ['Content-Type' => 'text/html'])]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fixtureDigest(array $overrides = []): array
{
    return [
        'summary' => 'Notes kept on the fixture site.',
        'key_points' => ['The fixture site keeps notes'],
        'suggested_tags' => ['notes'],
        'content_type' => 'post',
        'estimated_minutes' => 1,
        ...$overrides,
    ];
}

function enableFixturePlugin(): void
{
    test()->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true])->assertRedirect();
}

beforeEach(function () {
    ReceivedEvents::$events = [];
    ReceivedEvents::$tags = [];
});

test('the installed Plugin is listed for Owners, disabled until they enable it', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/plugins')
        ->where('plugins.0.id', 'fixture')
        ->where('plugins.0.name', 'Fixture')
        ->where('plugins.0.description', 'Implements every extension point, for tests.')
        ->where('plugins.0.enabled', false)
        ->where('plugins.0.available', true)
        ->where('plugins.0.settings.0.key', 'greeting')
        ->where('plugins.0.settings.1.key', 'token')
    );

    enableFixturePlugin();

    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page->where('plugins.0.enabled', true));
});

test("an enabled Plugin's ContentExtractor claims its URLs before the generic one, with the Workspace's settings", function () {
    serveFixturePage();
    DigestAgent::fake([fixtureDigest()]);
    $this->actingAs(User::factory()->create());
    enableFixturePlugin();
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Hello from this Workspace.']])->assertRedirect();

    $show = $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.title', 'Fixture: notes')
        ->where('bookmark.contentType', 'post')
        ->where('content', 'Notes from the fixture site. Hello from this Workspace.')
    );
});

test("a disabled Plugin's ContentExtractor does not run: the generic one reads the page", function () {
    ArticlePage::serve(FIXTURE_URL, 'Notes', ArticlePage::readableParagraphs('Notes from the fixture site.'));
    DigestAgent::fake([fixtureDigest()]);
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'article')
        ->where('bookmark.title', 'Notes')
    );
});

test("an enabled Plugin's Guardrails check the Workspace's Bookmarks and can Flag them", function () {
    serveFixturePage('Notes that look fixture-suspicious.');
    DigestAgent::fake([fixtureDigest(['summary' => 'Notes the fixture-doubt guardrail questions.'])]);
    $this->actingAs(User::factory()->create());
    enableFixturePlugin();

    $show = $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.flagReason', 'The fixture Plugin finds this Content suspicious. The fixture Plugin doubts this Digest.')
    );
});

test("a disabled Plugin's Guardrails do not run", function () {
    ArticlePage::serve(FIXTURE_URL, 'Notes', ArticlePage::readableParagraphs('Notes that look fixture-suspicious.'));
    DigestAgent::fake([fixtureDigest(['summary' => 'Notes the fixture-doubt guardrail questions.'])]);
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.flagReason', null)
    );
});

test('an enabled Plugin receives the public Bookmark events of the Workspace, with its settings', function () {
    serveFixturePage();
    DigestAgent::fake([fixtureDigest()]);
    $owner = User::factory()->create();
    $this->actingAs($owner);
    enableFixturePlugin();
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Hi.']]);

    $show = (string) $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location');
    $bookmarkId = basename($show);
    $this->put(route('bookmarks.note.update', $bookmarkId), ['note' => 'Read again.']);
    $this->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'keep']);
    $this->delete(route('bookmarks.destroy', $bookmarkId));

    expect(ReceivedEvents::for($bookmarkId))->toBe([
        'BookmarkCaptured',
        'ContentExtracted',
        'BookmarkEnriched',
        'BookmarkIndexed',
        'BookmarkNoteEdited',
        'BookmarkTagsEdited',
        'BookmarkDeleted',
    ])->and(array_values(array_unique(array_column(ReceivedEvents::$events, 'greeting'))))->toBe(['Hi.'])
        ->and(array_values(array_unique(array_column(ReceivedEvents::$events, 'workspaceId'))))->toBe([$owner->current_workspace_id]);
});

test("a disabled Plugin's listeners receive nothing", function () {
    ArticlePage::serve(FIXTURE_URL, 'Notes', ArticlePage::readableParagraphs('Notes from the fixture site.'));
    DigestAgent::fake([fixtureDigest()]);
    $this->actingAs(User::factory()->create());
    enableFixturePlugin();
    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => false])->assertRedirect();

    $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL]);

    expect(ReceivedEvents::$events)->toBe([]);
});

test("an enabled Plugin's BookmarkExporter is offered to Owners and exports what its BookmarkTagsEdited listener kept", function () {
    serveFixturePage();
    DigestAgent::fake([fixtureDigest()]);
    $this->actingAs(User::factory()->create());

    $this->get(route('plugins.exports.download', ['fixture', 'tags']))->assertNotFound();

    enableFixturePlugin();
    $bookmarkId = basename((string) $this->post(route('bookmarks.store'), ['url' => FIXTURE_URL])->headers->get('Location'));
    $this->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'Keep Me']);

    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plugins.0.exports', [['name' => 'Tags (JSON)', 'url' => route('plugins.exports.download', ['fixture', 'tags'])]])
    );

    $download = $this->get(route('plugins.exports.download', ['fixture', 'tags']))->assertOk()->assertDownload('fixture-tags.json');
    $file = $download->baseResponse;
    assert($file instanceof BinaryFileResponse);

    expect(json_decode((string) file_get_contents($file->getFile()->getPathname()), true))
        ->toBe([$bookmarkId => ['keep me', 'notes']]);
});
