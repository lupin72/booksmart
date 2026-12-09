<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Transcription;
use Tests\Support\ArticlePage;
use Tests\Support\PdfPage;
use Tests\Support\StoredRows;
use Tests\Support\WorkspaceFixture;

const DELETED_PDF_URL = 'https://fieldnotes.example/reports/forgotten-report.pdf';

beforeEach(function () {
    Storage::fake('local');
    DigestAgent::fake(fn () => [
        'summary' => 'Something worth forgetting.',
        'key_points' => ['It existed'],
        'suggested_tags' => ['ephemera'],
        'content_type' => 'pdf',
        'estimated_minutes' => 1,
    ]);
});

test('deleting a PDF Bookmark leaves no Content, Digest, Chunk, vector, tag or stored file behind', function () {
    $this->actingAs(User::factory()->create());
    $bookmarkId = PdfPage::capture(DELETED_PDF_URL, 'Forgotten Report');
    $this->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'keep me']);
    $this->put(route('bookmarks.note.update', $bookmarkId), ['note' => 'Quarterly figures for the board']);

    $this->get(route('bookmarks.show', $bookmarkId))->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('original.filename', 'forgotten-report.pdf')
    );
    expect(StoredRows::ofBookmark($bookmarkId))->toHaveKeys(['bookmark_contents', 'digests', 'chunks', 'search_documents', 'bookmark_originals', 'bookmark_tags']);

    $this->delete(route('bookmarks.destroy', $bookmarkId))->assertRedirect(route('bookmarks.index'));

    $this->get(route('bookmarks.show', $bookmarkId))->assertNotFound();
    $this->get(route('bookmarks.original', $bookmarkId))->assertNotFound();
    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));
    $this->get(route('search', ['q' => 'Forgotten Report']))->assertInertia(fn (Assert $page) => $page->has('results', 0));
    $this->get(route('search', ['q' => 'Quarterly figures']))->assertInertia(fn (Assert $page) => $page->has('results', 0));
    expect(StoredRows::ofBookmark($bookmarkId))->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test("a deleted Bookmark's tokens still count in the Workspace's Usage", function () {
    $this->actingAs(User::factory()->create());
    $bookmarkId = PdfPage::capture(DELETED_PDF_URL, 'Forgotten Report');

    $this->delete(route('bookmarks.destroy', $bookmarkId));

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->where('steps.0.step', 'enriching')
        ->where('steps.0.calls', 1)
        ->where('steps.1.step', 'indexing')
        ->where('steps.1.calls', 1)
    );
});

test('deleting a Bookmark in Processing frees its slot for a Bookmark waiting in line', function () {
    config(['queue.default' => 'database', 'booksmart.processing.concurrency_per_workspace' => 1]);
    $this->actingAs(User::factory()->create());
    $first = basename(ArticlePage::capture('https://slots.example/first', 'First in line', ArticlePage::readableParagraphs('Taking the only slot.')));
    ArticlePage::serve('https://slots.example/second', 'Second in line', ArticlePage::readableParagraphs('Waiting for a slot.'));
    $second = basename((string) $this->post(route('bookmarks.store'), ['url' => 'https://slots.example/second'])->headers->get('Location'));

    // Two workers pick up the Extractions: the first starts, the second waits.
    $this->artisan('queue:work', ['--once' => true, '--sleep' => 0, '--memory' => 1024]);
    $this->artisan('queue:work', ['--once' => true, '--sleep' => 0, '--memory' => 1024]);
    $this->get(route('bookmarks.show', $second))->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'pending'));

    $this->delete(route('bookmarks.destroy', $first));
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $this->get(route('bookmarks.show', $second))->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect(StoredRows::ofBookmark($first))->toBe([]);
});

/**
 * A video whose audio downloads and splits into two chunks (yt-dlp and ffmpeg
 * faked, ADR-0011), with Jobs waiting in the database queue. Returns the
 * video URL and the audio working directory.
 *
 * @return array{string, string}
 */
function serveForgottenTalk(): array
{
    $media = storage_path('framework/testing/media-delete-'.getmypid());
    config(['queue.default' => 'database', 'booksmart.processing.backoff' => [0], 'booksmart.media.path' => $media]);
    $video = 'https://www.youtube.com/watch?v=forgotten01';
    Http::fake(['www.youtube.com/*' => Http::response('', 200, ['Content-Type' => 'text/html'])]);
    Process::fake([
        '*yt-dlp*' => function (PendingProcess $process) {
            $command = (array) $process->command;

            if (in_array('--dump-single-json', $command, true)) {
                return Process::result(json_encode(['title' => 'A forgotten talk', 'duration' => 1200, 'id' => 'forgotten01'], JSON_THROW_ON_ERROR));
            }

            $output = $command[array_search('--output', $command, true) + 1];
            File::ensureDirectoryExists(dirname($output));
            file_put_contents(str_replace('%(ext)s', 'm4a', $output), 'downloaded audio');

            return Process::result();
        },
        '*ffmpeg*' => function (PendingProcess $process) {
            $command = (array) $process->command;
            $pattern = end($command);
            File::ensureDirectoryExists(dirname($pattern));
            file_put_contents(sprintf($pattern, 0), 'audio chunk 0');
            file_put_contents(sprintf($pattern, 1), 'audio chunk 1');

            return Process::result();
        },
    ]);
    Transcription::fake(fn () => 'Words nobody should read again.');

    return [$video, $media];
}

test('deleting a video Bookmark while it is transcribed removes its audio and chunk Transcripts', function () {
    [$video, $media] = serveForgottenTalk();
    $this->actingAs(User::factory()->create());

    $bookmarkId = basename((string) $this->post(route('bookmarks.store'), ['url' => $video])->headers->get('Location'));
    // Extraction hands over to the media worker, which downloads and splits
    // the audio, then transcribes the first chunk.
    $this->artisan('queue:work', ['--queue' => 'default', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);
    $this->artisan('queue:work', ['--queue' => 'media', '--once' => true, '--sleep' => 0, '--memory' => 1024]);
    $this->artisan('queue:work', ['--queue' => 'media', '--once' => true, '--sleep' => 0, '--memory' => 1024]);
    expect(File::allFiles($media))->not->toBe([])
        ->and(StoredRows::ofBookmark($bookmarkId))->toHaveKeys(['audio_chunks', 'media_recordings']);

    $this->delete(route('bookmarks.destroy', $bookmarkId))->assertRedirect(route('bookmarks.index'));

    expect(File::allFiles($media))->toBe([])
        ->and(StoredRows::ofBookmark($bookmarkId))->toBe([]);

    // The transcription jobs still queued find nothing to do and leave nothing behind.
    $this->artisan('queue:work', ['--queue' => 'default,media', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    expect(File::allFiles($media))->toBe([])
        ->and(StoredRows::ofBookmark($bookmarkId))->toBe([]);

    File::deleteDirectory($media);
});

test('a video Bookmark deleted before its audio is downloaded is never downloaded', function () {
    [$video, $media] = serveForgottenTalk();
    $this->actingAs(User::factory()->create());

    $bookmarkId = basename((string) $this->post(route('bookmarks.store'), ['url' => $video])->headers->get('Location'));
    $this->artisan('queue:work', ['--queue' => 'default', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    $this->delete(route('bookmarks.destroy', $bookmarkId));
    $this->artisan('queue:work', ['--queue' => 'default,media', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    Process::assertDidntRun(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'ffmpeg'));
    expect(File::isDirectory($media) ? File::allFiles($media) : [])->toBe([])
        ->and(StoredRows::ofBookmark($bookmarkId))->toBe([]);

    File::deleteDirectory($media);
});

test("a Member cannot delete another Workspace's Bookmark", function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    $bookmarkId = basename(ArticlePage::capture('https://other.example/kept', 'Kept elsewhere', ArticlePage::readableParagraphs('Still here.')));

    $this->actingAs(User::factory()->create());
    $this->delete(route('bookmarks.destroy', $bookmarkId))->assertNotFound();

    $this->actingAs($other->owner);
    $this->get(route('bookmarks.show', $bookmarkId))->assertOk();
});

test('a Member (not only an Owner) deletes a Bookmark of their Workspace', function () {
    $team = WorkspaceFixture::create();
    $member = User::factory()->create();
    $team->addMember($member);
    $member->forceFill(['current_workspace_id' => $team->id->value])->save();
    $this->actingAs($team->owner);
    $bookmarkId = basename(ArticlePage::capture('https://team.example/old-news', 'Old news', ArticlePage::readableParagraphs('Nobody needs this.')));

    $this->actingAs($member)->delete(route('bookmarks.destroy', $bookmarkId))->assertRedirect(route('bookmarks.index'));

    $this->actingAs($team->owner)->get(route('bookmarks.show', $bookmarkId))->assertNotFound();
});
