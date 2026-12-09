<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Identity\CurrentWorkspace;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\RecordedBroadcasts;
use Tests\Support\WorkspaceFixture;

const LIVE_URL = 'https://fieldnotes.example/2026/03/slow-web';

beforeEach(function () {
    $this->broadcasts = RecordedBroadcasts::record();
});

/**
 * The Processing changes broadcast so far, as [bookmark id, state, failed step, reason].
 *
 * @return list<array{string, string, ?string, ?string}>
 */
function broadcastProcessingChanges(): array
{
    /** @var list<array{channel: string, event: string, payload: array{id: string, state: string, failedStep: ?string, failureReason: ?string}}> $sent */
    $sent = test()->broadcasts->sent;

    return array_values(array_map(
        fn (array $broadcast) => [$broadcast['payload']['id'], $broadcast['payload']['state'], $broadcast['payload']['failedStep'], $broadcast['payload']['failureReason']],
        array_filter($sent, fn (array $broadcast) => $broadcast['event'] === 'bookmark.processing'),
    ));
}

/**
 * Serves the article page; while `$readable` (read at request time) is false
 * it has no readable text, so Extraction fails.
 */
function serveLivePage(bool &$readable = true): void
{
    Http::fake([LIVE_URL => function () use (&$readable) {
        return Http::response(
            $readable
                ? (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html'))
                : '<html><body><nav>Home</nav></body></html>',
            200,
            ['Content-Type' => 'text/html'],
        );
    }]);
}

/**
 * @return array<string, mixed>
 */
function liveDigest(): array
{
    return [
        'summary' => 'Lighter pages respect the reader.',
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => ['web performance'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

function captureLive(): string
{
    return basename((string) test()->post(route('bookmarks.store'), ['url' => LIVE_URL])->headers->get('Location'));
}

/**
 * Broadcasting with a real (Reverb) driver, so channel authorisation runs;
 * signing the reply happens locally, nothing is sent.
 */
function useReverbBroadcaster(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->purge('reverb');

    // Channels are registered on the driver that was default at boot.
    require base_path('routes/channels.php');
}

test('every Processing state of a Captured Bookmark is broadcast on its Workspace channel', function () {
    serveLivePage();
    DigestAgent::fake([liveDigest()]);
    $this->actingAs(User::factory()->create());
    $workspaceId = app(CurrentWorkspace::class)->id()->value;

    $bookmarkId = captureLive();

    // Queues run synchronously in tests, so nested steps may broadcast before
    // the step that started them: only the set of states is meaningful here.
    expect(broadcastProcessingChanges())->toEqualCanonicalizing([
        [$bookmarkId, 'pending', null, null],
        [$bookmarkId, 'extracting', null, null],
        [$bookmarkId, 'enriching', null, null],
        [$bookmarkId, 'indexing', null, null],
        [$bookmarkId, 'ready', null, null],
    ]);
    expect($this->broadcasts->sent)->toContain([
        'channel' => "private-workspace.{$workspaceId}",
        'event' => 'bookmark.processing',
        'payload' => ['id' => $bookmarkId, 'state' => 'ready', 'failedStep' => null, 'failureReason' => null],
    ])->and(array_unique(array_column($this->broadcasts->sent, 'channel')))->toBe(["private-workspace.{$workspaceId}"]);
});

test('a failed step and its Retry are broadcast', function () {
    $readable = false;
    serveLivePage($readable);
    DigestAgent::fake([liveDigest()]);
    $this->actingAs(User::factory()->create());
    $bookmarkId = captureLive();

    expect(broadcastProcessingChanges())->toContain(
        [$bookmarkId, 'failed', 'extracting', 'No readable text was found on the page.'],
    );

    $readable = true;
    $before = count(broadcastProcessingChanges());
    $this->post(route('bookmarks.retry', $bookmarkId))->assertRedirect();

    // Retry waits for a Processing slot like a new Capture: Pending first.
    expect(array_slice(broadcastProcessingChanges(), $before))->toEqualCanonicalizing([
        [$bookmarkId, 'pending', null, null],
        [$bookmarkId, 'extracting', null, null],
        [$bookmarkId, 'enriching', null, null],
        [$bookmarkId, 'indexing', null, null],
        [$bookmarkId, 'ready', null, null],
    ]);
});

test('Reprocess is broadcast from Pending again', function () {
    serveLivePage();
    DigestAgent::fake([liveDigest(), liveDigest()]);
    $this->actingAs(User::factory()->create());
    $bookmarkId = captureLive();

    $before = count(broadcastProcessingChanges());
    $this->post(route('bookmarks.reprocess', $bookmarkId))->assertRedirect();

    expect(array_slice(broadcastProcessingChanges(), $before))->toEqualCanonicalizing([
        [$bookmarkId, 'pending', null, null],
        [$bookmarkId, 'extracting', null, null],
        [$bookmarkId, 'enriching', null, null],
        [$bookmarkId, 'indexing', null, null],
        [$bookmarkId, 'ready', null, null],
    ]);
});

test('a Member may listen to the channel of their Workspace', function () {
    useReverbBroadcaster();
    $this->actingAs(User::factory()->create());
    $workspaceId = app(CurrentWorkspace::class)->id()->value;

    $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-workspace.{$workspaceId}",
    ])->assertOk()->assertJsonStructure(['auth']);
});

test('a Member may listen to another Workspace they joined, not only the current one', function () {
    useReverbBroadcaster();
    $member = User::factory()->create();
    $other = WorkspaceFixture::create()->addMember($member);
    $this->actingAs($member);

    $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-workspace.{$other->id->value}",
    ])->assertOk();
});

test('nobody may listen to the channel of a Workspace they are not a Member of', function () {
    useReverbBroadcaster();
    $other = WorkspaceFixture::create();
    $this->actingAs(User::factory()->create());

    $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-workspace.{$other->id->value}",
    ])->assertForbidden();
});

test('guests may not listen to any Workspace channel', function () {
    useReverbBroadcaster();
    $other = WorkspaceFixture::create();

    $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-workspace.{$other->id->value}",
    ])->assertForbidden();
});

test('pages tell the browser where to listen when Reverb broadcasts', function () {
    useReverbBroadcaster();
    config(['broadcasting.connections.reverb.browser' => ['host' => 'books.example', 'port' => 443, 'scheme' => 'https']]);
    $this->actingAs(User::factory()->create());

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('broadcasting', ['key' => 'test-key', 'host' => 'books.example', 'port' => 443, 'scheme' => 'https'])
    );
});

test('without a browser host for Reverb, pages listen on the host they were served from', function () {
    useReverbBroadcaster();
    config(['broadcasting.connections.reverb.browser' => ['host' => '', 'port' => 8080, 'scheme' => 'http']]);
    $this->actingAs(User::factory()->create());

    $this->get('http://books.internal/bookmarks')->assertInertia(fn (Assert $page) => $page
        ->where('broadcasting.host', 'books.internal')
        ->where('broadcasting.port', 8080)
    );
});

test('pages fall back to polling when nothing broadcasts', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->where('broadcasting', null));
});
