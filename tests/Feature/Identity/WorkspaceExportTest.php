<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Identity\Infrastructure\WorkspaceExportReadyNotification;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ArticlePage;
use Tests\Support\PdfPage;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    DigestAgent::fake(fn () => [
        'summary' => 'A summary worth keeping.',
        'key_points' => ['First point', 'Second point'],
        'suggested_tags' => ['archive'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);
});

/**
 * The download link of the export the Owner was notified about.
 */
function exportLinkSentTo(User $owner): string
{
    $link = null;

    Notification::assertSentTo($owner, WorkspaceExportReadyNotification::class, function (WorkspaceExportReadyNotification $notification) use (&$link) {
        $link = $notification->downloadUrl;

        return true;
    });

    return (string) $link;
}

/**
 * Every file of the downloaded archive, by path.
 *
 * @return array<string, string>
 */
function archiveEntries(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, $response->streamedContent());

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $entries[$name] = (string) $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($path);
    ksort($entries);

    return $entries;
}

test('an Owner exports the Workspace in the background and downloads it from the emailed link', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $pdf = PdfPage::capture('https://reports.example/annual.pdf', 'Annual report');
    $article = basename(ArticlePage::capture('https://blog.example/slow-web', 'The slow web', ArticlePage::readableParagraphs('Lighter pages respect readers.')));
    $this->post(route('bookmarks.tags.store', $article), ['tag' => 'reading list']);
    $this->put(route('bookmarks.favourite.store', $article));
    $this->put(route('bookmarks.read.store', $article));
    $this->put(route('bookmarks.note.update', $article), ['note' => 'Quote it in the talk.']);

    $this->post(route('workspace.export'))->assertRedirect();

    $response = $this->get(exportLinkSentTo($owner))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/zip')
        ->and($response->headers->get('Content-Disposition'))->toContain('.zip');

    $entries = archiveEntries($response);
    expect(array_keys($entries))->toBe([
        "bookmarks/{$pdf}.json",
        "bookmarks/{$article}.json",
        "originals/{$pdf}/annual.pdf",
        'workspace.json',
    ])
        ->and($entries["originals/{$pdf}/annual.pdf"])->toBe((string) file_get_contents(base_path('tests/Fixtures/pdfs/slower-web-report.pdf')));

    $workspace = json_decode($entries['workspace.json'], true);
    expect($workspace['name'])->toBe(WorkspaceFixture::personalOf($owner)->name)
        ->and($workspace['bookmarks'])->toBe(2);

    $exported = json_decode($entries["bookmarks/{$article}.json"], true);
    expect($exported)->toMatchArray([
        'url' => 'https://blog.example/slow-web',
        'title' => 'The slow web',
        'tags' => ['archive', 'reading list'],
        'userTags' => ['reading list'],
        'favourite' => true,
        'read' => true,
        'note' => 'Quote it in the talk.',
        'original' => null,
    ])
        ->and($exported['content'])->toContain('Lighter pages respect readers.')
        ->and($exported['digest'])->toMatchArray([
            'summary' => 'A summary worth keeping.',
            'keyPoints' => ['First point', 'Second point'],
            'estimatedMinutes' => 3,
        ]);

    expect(json_decode($entries["bookmarks/{$pdf}.json"], true))->toMatchArray([
        'favourite' => false,
        'read' => false,
        'note' => null,
    ]);
    expect(json_decode($entries["bookmarks/{$pdf}.json"], true)['original'])->toMatchArray([
        'filename' => 'annual.pdf',
        'mediaType' => 'application/pdf',
        'path' => "originals/{$pdf}/annual.pdf",
    ]);
});

test('the export is built by a worker, not while the Owner waits', function () {
    config(['queue.default' => 'database']);
    $owner = User::factory()->create();
    $this->actingAs($owner);

    $this->post(route('workspace.export'))->assertRedirect();
    Notification::assertNothingSent();

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $this->get(exportLinkSentTo($owner))->assertOk();
});

test('the download link expires', function () {
    config(['booksmart.exports.link_ttl_minutes' => 60]);
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $this->post(route('workspace.export'));
    $link = exportLinkSentTo($owner);

    $this->travel(61)->minutes();

    $this->get($link)->assertForbidden();
});

test('expired export archives are deleted from storage', function () {
    config(['booksmart.exports.link_ttl_minutes' => 60]);
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $this->post(route('workspace.export'));
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);

    $this->travel(30)->minutes();
    $this->artisan('booksmart:prune-exports')->assertSuccessful();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);

    $this->travel(31)->minutes();
    $this->artisan('booksmart:prune-exports')->assertSuccessful();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('only an Owner of the exported Workspace can use the link', function () {
    $owner = User::factory()->create();
    $team = WorkspaceFixture::personalOf($owner);
    $member = User::factory()->create();
    $team->addMember($member);
    $this->actingAs($owner);
    $this->post(route('workspace.export'));
    $link = exportLinkSentTo($owner);

    $this->actingAs($member)->get($link)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($link)->assertNotFound();
});

test('an export holds nothing of another Workspace', function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    PdfPage::capture('https://secret.example/plans.pdf', 'Secret plans');
    $other->remember('https://secret.example/plans.pdf', 'Secret plans', 'plans.pdf');

    $owner = User::factory()->create();
    $this->actingAs($owner);
    ArticlePage::capture('https://blog.example/mine', 'Mine', ArticlePage::readableParagraphs('My own article.'));
    $this->post(route('workspace.export'));

    $entries = archiveEntries($this->get(exportLinkSentTo($owner)));

    expect($entries)->toHaveCount(2)
        ->and($entries)->toHideWorkspace($other);
});

test('a Workspace export is deleted with the Workspace', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $this->post(route('workspace.export'));
    $link = exportLinkSentTo($owner);

    $this->delete(route('workspace.destroy'), ['password' => 'password']);

    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->get($link)->assertNotFound();
});
