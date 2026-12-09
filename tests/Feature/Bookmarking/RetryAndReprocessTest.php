<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

const RETRY_URL = 'https://fieldnotes.example/2026/03/slow-web';

/**
 * @param  list<string>  $tags
 * @return array<string, mixed>
 */
function retryDigest(string $summary = 'Lighter pages respect the reader.', array $tags = ['web performance', 'web design']): array
{
    return [
        'summary' => $summary,
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => $tags,
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

function slowWebPage(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html'));
}

function captureForRetry(): string
{
    return (string) test()->post(route('bookmarks.store'), ['url' => RETRY_URL])->headers->get('Location');
}

test('a Failed Bookmark shows the failed step and reason in the list and the detail', function () {
    Http::fake([RETRY_URL => fn () => Http::response('<html><body><nav>Home</nav></body></html>', 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = captureForRetry();

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bookmarks.0.processing.state', 'failed')
        ->where('bookmarks.0.processing.failedStep', 'extracting')
        ->where('bookmarks.0.processing.failureReason', 'No readable text was found on the page.')
    );
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'No readable text was found on the page.')
    );
});

test('retrying a failed Extraction runs Extraction again and goes on to Ready', function () {
    $pageIsUp = false;
    Http::fake([RETRY_URL => function () use (&$pageIsUp) {
        return $pageIsUp
            ? Http::response(slowWebPage(), 200, ['Content-Type' => 'text/html'])
            : Http::response('<html><body><nav>Home</nav></body></html>', 200, ['Content-Type' => 'text/html']);
    }]);
    DigestAgent::fake([retryDigest()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = captureForRetry();

    $pageIsUp = true;
    $this->post(route('bookmarks.retry', basename($show)))->assertRedirect($show);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.processing.failedStep', null)
        ->where('bookmark.title', 'The case for a slower web')
        ->where('digest.summary', 'Lighter pages respect the reader.')
    );
    DigestAgent::assertPromptedTimes(1);
});

test('retrying a failed Enrichment does not extract again', function () {
    Http::fake([RETRY_URL => fn () => Http::response(slowWebPage(), 200, ['Content-Type' => 'text/html'])]);
    // An invalid Digest is asked for once more before the step Fails (ADR-0009).
    DigestAgent::fake([['summary' => '', 'key_points' => 'nope'], ['summary' => 'still nope'], retryDigest()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = captureForRetry();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.failedStep', 'enriching'));
    Http::assertSentCount(2); // the HEAD at Capture and the GET during Extraction

    $this->post(route('bookmarks.retry', basename($show)))->assertRedirect($show);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('digest.summary', 'Lighter pages respect the reader.')
    );
    Http::assertSentCount(2);
    DigestAgent::assertPromptedTimes(3);
});

test('only a Failed Bookmark can be retried', function () {
    Http::fake([RETRY_URL => fn () => Http::response(slowWebPage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([retryDigest()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = captureForRetry();

    $this->post(route('bookmarks.retry', basename($show)))->assertConflict();

    DigestAgent::assertPromptedTimes(1);
});

test('Reprocess restarts at Extraction and ends Ready with a fresh Digest', function () {
    $title = 'The case for a slower web';
    Http::fake([RETRY_URL => function () use (&$title) {
        return Http::response(str_replace('The case for a slower web', $title, slowWebPage()), 200, ['Content-Type' => 'text/html']);
    }]);
    DigestAgent::fake([retryDigest('First Digest.'), retryDigest('Fresh Digest.')])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = captureForRetry();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('digest.summary', 'First Digest.'));

    $title = 'The case for a slower web, revisited';
    $this->post(route('bookmarks.reprocess', basename($show)))->assertRedirect($show);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.title', 'The case for a slower web, revisited')
        ->where('digest.summary', 'Fresh Digest.')
    );
    DigestAgent::assertPromptedTimes(2);
});

test('a Bookmark that is still being processed cannot be Reprocessed', function () {
    config(['queue.default' => 'database']);
    Http::fake([RETRY_URL => fn () => Http::response(slowWebPage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = captureForRetry();

    $this->post(route('bookmarks.reprocess', basename($show)))->assertConflict();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'pending'));
});

test("another Workspace's Bookmark cannot be retried or Reprocessed", function () {
    $other = WorkspaceFixture::create('Mallory');
    Http::fake([RETRY_URL => fn () => Http::response('<html><body><nav>Home</nav></body></html>', 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs($other->owner);
    $theirs = basename(captureForRetry());
    $other->remember($theirs, RETRY_URL);

    $this->actingAs(User::factory()->create());

    expect($this->post(route('bookmarks.retry', $theirs))->assertNotFound())->toHideWorkspace($other);
    expect($this->post(route('bookmarks.reprocess', $theirs))->assertNotFound())->toHideWorkspace($other);
    expect($this->post(route('bookmarks.retry', 'not-a-uuid'))->assertNotFound());

    Http::assertSentCount(2);
});
