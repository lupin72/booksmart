<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Prompts\AgentPrompt;
use Tests\Support\WorkspaceFixture;

const PDF_URL = 'https://fieldnotes.example/reports/slower-web-report.pdf';

/** What pdfinfo prints for tests/Fixtures/pdfs/slower-web-report.pdf (recorded). */
const PDF_INFO = <<<'TXT'
    Title:           Field Notes on a Slower Web
    Author:          Marta Lindqvist
    CreationDate:    2026-03-14T10:00:00Z
    Custom Metadata: no
    Metadata Stream: no
    Tagged:          no
    UserProperties:  no
    Suspects:        no
    Form:            none
    JavaScript:      no
    Pages:           2
    Encrypted:       no
    Page size:       612 x 792 pts (letter)
    Page rot:        0
    File size:       1207 bytes
    Optimized:       no
    PDF version:     1.4
    TXT;

/** What pdftotext prints for the same file (recorded): pages end with a form feed. */
const PDF_TEXT = "Field Notes on a Slower Web\nA short report on page weight and attention.\nEvery year the median web page grows heavier.\n\n\f"
    ."Recommendations\nSet a page weight budget and treat that number as the one that matters.\n\n\f";

function pdfFixture(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/pdfs/slower-web-report.pdf'));
}

/**
 * @param  array<string, string>  $headers
 */
function servePdf(string $url = PDF_URL, array $headers = []): void
{
    Http::fake([$url => fn () => Http::response(pdfFixture(), 200, $headers + ['Content-Type' => 'application/pdf'])]);
}

function fakePdfTools(string $info = PDF_INFO, string $text = PDF_TEXT): void
{
    Process::fake([
        '*pdfinfo*' => Process::result(output: $info),
        '*pdftotext*' => Process::result(output: $text),
    ]);
}

/**
 * @return array<string, mixed>
 */
function pdfDigest(): array
{
    return [
        'summary' => 'A report arguing for lighter pages and a page weight budget.',
        'key_points' => ['Pages grow heavier every year', 'Set a page weight budget'],
        'suggested_tags' => ['web performance'],
        'content_type' => 'pdf',
        'estimated_minutes' => 2,
    ];
}

beforeEach(function () {
    Storage::fake('local');
    DigestAgent::fake([pdfDigest()])->preventStrayPrompts();
});

test('a captured PDF reaches Ready with its text as Content, its metadata and a PDF Digest', function () {
    servePdf();
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.title', 'Field Notes on a Slower Web')
        ->where('bookmark.author', 'Marta Lindqvist')
        ->where('bookmark.publishedAt', '2026-03-14')
        ->where('bookmark.contentType', 'pdf')
        ->where('content', "Field Notes on a Slower Web\nA short report on page weight and attention.\nEvery year the median web page grows heavier.\n\n"
            ."Recommendations\nSet a page weight budget and treat that number as the one that matters.")
        ->where('digest.contentType', 'pdf')
        ->where('original.pageCount', 2)
        ->where('original.sizeBytes', strlen(pdfFixture()))
        ->where('original.filename', 'slower-web-report.pdf')
    );

    Process::assertRan(fn (PendingProcess $process) => is_array($process->command) && $process->command[0] === 'pdftotext');
    DigestAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains((string) $prompt->agent->instructions(), 'deciding whether to read the document'));
});

test('a Member of the Workspace downloads the stored original PDF', function () {
    servePdf();
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = (string) $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');
    $bookmarkId = basename($show);

    $response = $this->get(route('bookmarks.original', $bookmarkId))->assertOk();

    expect($response->streamedContent())->toBe(pdfFixture())
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('slower-web-report.pdf');
});

test("another Workspace's original PDF is not found", function () {
    servePdf();
    fakePdfTools();
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    $otherShow = (string) $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');

    $this->actingAs(User::factory()->create());

    $this->get(route('bookmarks.original', basename($otherShow)))->assertNotFound();
});

test('a Bookmark with no stored original has nothing to download', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('bookmarks.original', '0199a1b2-0000-7000-8000-000000000000'))->assertNotFound();
});

test('a URL that serves a PDF without a .pdf extension is extracted as a PDF', function () {
    $url = 'https://papers.example/download?id=42';
    servePdf($url);
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'pdf')
        ->where('bookmark.title', 'Field Notes on a Slower Web')
        ->where('original.pageCount', 2)
        ->where('original.filename', 'field-notes-on-a-slower-web.pdf')
    );
});

test('a PDF without a .pdf extension gets the PDF size limit, not the page limit', function () {
    config(['booksmart.fetch.max_bytes' => 1024, 'booksmart.pdf.max_bytes' => 10 * 1024 * 1024]);
    $url = 'https://papers.example/download?id=43';
    servePdf($url);
    fakePdfTools();
    $this->actingAs(User::factory()->create());
    expect(strlen(pdfFixture()))->toBeGreaterThan(1024);

    $show = $this->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'pdf')
    );
});

test('a PDF without a .pdf extension over the PDF size limit fails with the PDF reason', function () {
    config(['booksmart.pdf.max_bytes' => 1024 * 1024]);
    $url = 'https://papers.example/download?id=44';
    servePdf($url, ['Content-Length' => (string) (5 * 1024 * 1024)]);
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failureReason', 'The PDF is larger than the 1 MB limit.')
    );
});

test('a PDF larger than the configured maximum fails with a clear reason before it is downloaded', function () {
    config(['booksmart.pdf.max_bytes' => 1024 * 1024]);
    servePdf(headers: ['Content-Length' => (string) (5 * 1024 * 1024)]);
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'The PDF is larger than the 1 MB limit.')
        ->where('original', null)
    );

    Process::assertNothingRan();
    Http::assertSent(fn (Request $request) => $request->url() === PDF_URL);
});

test('a PDF with no extractable text fails with a clear reason', function () {
    servePdf();
    fakePdfTools(text: "\f\f");
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failureReason', 'The PDF has no text to read (it may be a scanned document).')
    );
});

test('a .pdf address that does not serve a PDF fails with a clear reason', function () {
    Http::fake([PDF_URL => fn () => Http::response('<html><body>Login required</body></html>', 200, ['Content-Type' => 'text/html'])]);
    fakePdfTools();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => PDF_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failureReason', 'The address does not serve a PDF.')
    );

    Process::assertNothingRan();
});
