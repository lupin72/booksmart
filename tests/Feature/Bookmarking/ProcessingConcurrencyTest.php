<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Imports;

/**
 * Serves the recorded article at every URL of fieldnotes.example, except
 * the "/empty" ones, which have no readable text.
 */
function serveArticlesInLine(): void
{
    Http::fake(['https://fieldnotes.example/*' => fn ($request) => Http::response(
        str_contains($request->url(), '/empty')
            ? '<html><body><nav><a href="/">Home</a></nav></body></html>'
            : file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
}

function digestInLine(): array
{
    return [
        'summary' => 'The modern web is heavy; lighter pages respect readers.',
        'key_points' => ['Page weight is a choice', 'Attention is the real cost'],
        'suggested_tags' => ['web performance'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

/**
 * Capture a URL in the acting user's current Workspace; returns the
 * Bookmark's page.
 */
function captureInLine(string $url): string
{
    return (string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');
}

/**
 * Run the next queued job, like one worker picking it up.
 */
function runNextJob(): void
{
    test()->artisan('queue:work', ['--once' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();
}

function runQueueUntilEmpty(): void
{
    test()->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();
}

function processingStateOf(string $page): string
{
    $state = '';
    test()->get($page)->assertInertia(function (Assert $page) use (&$state) {
        $state = $page->toArray()['props']['bookmark']['processing']['state'];
    });

    return $state;
}

beforeEach(function () {
    // Jobs wait in the database queue until a worker runs, like in production.
    config(['queue.default' => 'database', 'booksmart.processing.backoff' => [0]]);
    serveArticlesInLine();
    DigestAgent::fake(fn () => digestInLine());
});

test('by default a Workspace processes three Bookmarks at a time; the others stay Pending and start later', function () {
    $this->actingAs(User::factory()->create());

    $pages = array_map(fn (int $i) => captureInLine("https://fieldnotes.example/posts/{$i}"), range(1, 4));

    // Four workers each pick up one Extraction.
    foreach (range(1, 4) as $_) {
        runNextJob();
    }

    expect(array_map(processingStateOf(...), $pages))
        ->toBe(['enriching', 'enriching', 'enriching', 'pending']);

    runQueueUntilEmpty();

    expect(array_map(processingStateOf(...), $pages))
        ->toBe(['ready', 'ready', 'ready', 'ready']);
});

test("one Workspace's backlog does not delay another Workspace's Processing", function () {
    config(['booksmart.processing.concurrency_per_workspace' => 1]);
    $busy = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($busy);
    $backlog = array_map(fn (int $i) => captureInLine("https://fieldnotes.example/backlog/{$i}"), range(1, 3));
    $this->actingAs($other);
    $page = captureInLine('https://fieldnotes.example/posts/other');

    foreach (range(1, 4) as $_) {
        runNextJob();
    }

    expect(processingStateOf($page))->toBe('enriching');
    $this->actingAs($busy);
    expect(array_map(processingStateOf(...), $backlog))->toBe(['enriching', 'pending', 'pending']);

    runQueueUntilEmpty();

    expect(array_map(processingStateOf(...), $backlog))->toBe(['ready', 'ready', 'ready']);
    $this->actingAs($other);
    expect(processingStateOf($page))->toBe('ready');
});

test('a Bookmark that fails frees its slot, and the Bookmark that waited longest starts next', function () {
    config(['booksmart.processing.concurrency_per_workspace' => 1]);
    $this->actingAs(User::factory()->create());

    $first = captureInLine('https://fieldnotes.example/posts/1');
    $failing = captureInLine('https://fieldnotes.example/empty/2');
    $last = captureInLine('https://fieldnotes.example/posts/3');

    // Each Extraction is picked up; only the first one may start.
    runNextJob();
    runNextJob();
    runNextJob();
    expect([processingStateOf($first), processingStateOf($failing), processingStateOf($last)])
        ->toBe(['enriching', 'pending', 'pending']);

    runNextJob(); // the first is Enriched
    expect(processingStateOf($first))->toBe('indexing');

    runNextJob(); // the first is Indexed (Ready): the one that waited longest is let in
    runNextJob();
    expect([processingStateOf($first), processingStateOf($failing), processingStateOf($last)])
        ->toBe(['ready', 'failed', 'pending']);

    runNextJob(); // its failure freed the slot
    expect(processingStateOf($last))->toBe('enriching');

    runQueueUntilEmpty();
    expect(processingStateOf($last))->toBe('ready');
});

test('a Bookmark Captured by hand during a large Import goes ahead of the imported Bookmarks waiting in line', function () {
    config(['booksmart.processing.concurrency_per_workspace' => 1]);
    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.enabled.update', 'import'), ['enabled' => true]);

    $this->post(route('imports.store'), [
        'source' => 'import/netscape-html',
        'file' => UploadedFile::fake()->createWithContent('bookmarks.html', implode("\n", [
            '<!DOCTYPE NETSCAPE-Bookmark-file-1>',
            '<DL><p>',
            '<DT><A HREF="https://fieldnotes.example/imported/1">One</A>',
            '<DT><A HREF="https://fieldnotes.example/imported/2">Two</A>',
            '<DT><A HREF="https://fieldnotes.example/imported/3">Three</A>',
            '</DL><p>',
        ])),
    ]);
    Imports::run();
    $manual = captureInLine('https://fieldnotes.example/posts/by-hand');
    $imported = fn () => collect($this->get(route('bookmarks.index'))->inertiaProps('bookmarks'))
        ->filter(fn (array $bookmark) => str_contains($bookmark['url'], '/imported/'))
        ->sortBy('url')
        ->map(fn (array $bookmark) => $bookmark['processing']['state'])
        ->values()
        ->all();

    // Every Extraction is picked up; only the first imported Bookmark may start.
    foreach (range(1, 4) as $_) {
        runNextJob();
    }
    expect($imported())->toBe(['enriching', 'pending', 'pending'])
        ->and(processingStateOf($manual))->toBe('pending');

    runNextJob(); // the first imported Bookmark is Enriched
    runNextJob(); // ... and Indexed (Ready): the Bookmark Captured by hand is let in first
    runNextJob();

    expect(processingStateOf($manual))->toBe('enriching')
        ->and($imported())->toBe(['ready', 'pending', 'pending']);

    runQueueUntilEmpty();
    expect($imported())->toBe(['ready', 'ready', 'ready']);
});

test('Reprocessing every out-of-date Digest waits in the same line', function () {
    config(['booksmart.processing.concurrency_per_workspace' => 1]);
    $this->actingAs(User::factory()->create());

    $pages = array_map(fn (int $i) => captureInLine("https://fieldnotes.example/posts/{$i}"), range(1, 2));
    runQueueUntilEmpty();

    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer. One sentence summary.',
        'customFields' => [],
    ])->assertRedirect(route('templates.index'));
    $this->post(route('templates.reprocess'))->assertRedirect(route('templates.index'));

    runNextJob();
    runNextJob();
    expect(array_map(processingStateOf(...), $pages))->toBe(['enriching', 'pending']);

    runQueueUntilEmpty();
    expect(array_map(processingStateOf(...), $pages))->toBe(['ready', 'ready']);
});
