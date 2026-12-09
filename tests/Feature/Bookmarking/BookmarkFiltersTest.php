<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/**
 * @return array<string, mixed>
 */
function filterDigest(string $contentType, string $tag): array
{
    return [
        'summary' => 'A summary.',
        'key_points' => ['A point'],
        'suggested_tags' => [$tag],
        'content_type' => $contentType,
        'estimated_minutes' => 3,
    ];
}

function captureFilterArticle(string $url, string $title, string $tag): string
{
    Http::fake([$url => fn () => Http::response(
        "<html lang=\"en\"><head><title>{$title}</title></head><body><article><h1>{$title}</h1><p>".str_repeat("{$title} explains something worth keeping. ", 10).'</p></article></body></html>',
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake([filterDigest('article', $tag)]);

    return basename((string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location'));
}

function captureFilterPdf(string $url, string $tag): string
{
    Http::fake([$url => fn () => Http::response(
        (string) file_get_contents(base_path('tests/Fixtures/pdfs/slower-web-report.pdf')),
        200,
        ['Content-Type' => 'application/pdf'],
    )]);
    Process::fake([
        '*pdfinfo*' => Process::result(output: "Title:           Budget report\nPages:           1\n"),
        '*pdftotext*' => Process::result(output: str_repeat('Set a page weight budget. ', 20)."\f"),
    ]);
    DigestAgent::fake([filterDigest('pdf', $tag)]);

    return basename((string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location'));
}

function captureFilterFailure(string $url): string
{
    Http::fake([$url => fn () => Http::response('<html><body><nav><a href="/">Home</a></nav></body></html>', 200, ['Content-Type' => 'text/html'])]);

    return basename((string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location'));
}

/**
 * @param  array<string, string>  $filters
 * @return list<string> the ids of the listed Bookmarks, newest first
 */
function listedBookmarks(array $filters): array
{
    $ids = [];

    test()->get(route('bookmarks.index', $filters))->assertInertia(function (Assert $page) use (&$ids) {
        /** @var list<array{id: string}> $bookmarks */
        $bookmarks = $page->toArray()['props']['bookmarks'];
        $ids = array_column($bookmarks, 'id');
    });

    return $ids;
}

beforeEach(function () {
    Storage::fake('local');
    $this->member = User::factory()->create();
    $this->actingAs($this->member);

    $this->design = captureFilterArticle('https://filters.example/design', 'Design systems', 'design');
    $this->report = captureFilterPdf('https://filters.example/report.pdf', 'web performance');
    $this->broken = captureFilterFailure('https://filters.example/broken');

    $this->put(route('bookmarks.favourite.store', $this->design));
    $this->put(route('bookmarks.read.store', $this->design));
});

test('the list filters by tag, Content Type, favourite, read state and Processing state', function () {
    expect(listedBookmarks([]))->toBe([$this->broken, $this->report, $this->design])
        ->and(listedBookmarks(['tag' => 'design']))->toBe([$this->design])
        ->and(listedBookmarks(['type' => 'pdf']))->toBe([$this->report])
        ->and(listedBookmarks(['favourite' => '1']))->toBe([$this->design])
        ->and(listedBookmarks(['read' => 'read']))->toBe([$this->design])
        ->and(listedBookmarks(['read' => 'unread']))->toBe([$this->broken, $this->report])
        ->and(listedBookmarks(['state' => 'failed']))->toBe([$this->broken])
        ->and(listedBookmarks(['state' => 'ready']))->toBe([$this->report, $this->design]);
});

test('filters combine with each other', function () {
    expect(listedBookmarks(['state' => 'ready', 'read' => 'unread']))->toBe([$this->report])
        ->and(listedBookmarks(['state' => 'failed', 'read' => 'unread']))->toBe([$this->broken])
        ->and(listedBookmarks(['type' => 'article', 'favourite' => '1', 'tag' => 'design']))->toBe([$this->design])
        ->and(listedBookmarks(['type' => 'pdf', 'favourite' => '1']))->toBe([]);
});

test('the page shows the active filters and the choices for each', function () {
    $this->get(route('bookmarks.index', ['tag' => 'design', 'read' => 'unread', 'state' => 'nonsense']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', [
                'tag' => 'design',
                'type' => null,
                'favourite' => false,
                'read' => 'unread',
                'state' => null,
            ])
            ->where('filterChoices.tags', ['design', 'web performance'])
            ->where('filterChoices.types', ['article', 'video', 'pdf', 'post'])
            ->where('filterChoices.states', ['pending', 'extracting', 'enriching', 'indexing', 'ready', 'failed'])
        );
});

test("filters never reveal another Workspace's Bookmarks or tags", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = captureFilterArticle('https://mallory.example/design', 'Mallory design', 'mallory-design');
    $this->put(route('bookmarks.favourite.store', $theirs));
    $other->remember($theirs, 'Mallory design', 'mallory-design');

    $this->actingAs($this->member);

    expect($this->get(route('bookmarks.index', ['favourite' => '1', 'type' => 'article', 'state' => 'ready']))->assertOk())->toHideWorkspace($other)
        ->and(listedBookmarks(['favourite' => '1']))->toBe([$this->design])
        ->and(listedBookmarks(['tag' => 'mallory-design']))->toBe([]);
});
