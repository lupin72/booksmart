<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Files\LocalAudio;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;

const VIDEO_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function recordingMetadata(array $overrides = []): array
{
    /** @var array<string, mixed> $metadata */
    $metadata = json_decode((string) file_get_contents(base_path('tests/Fixtures/media/youtube-talk.json')), true);

    return [...$metadata, ...$overrides];
}

/**
 * Fakes yt-dlp and ffmpeg (outside processes, ADR-0011). The download writes
 * an audio file where yt-dlp was told to, and the split writes one file per
 * ~10-minute chunk, like the real tools do.
 *
 * @param  array<string, mixed>  $metadata
 */
function fakeMediaTools(array $metadata, int $chunks): void
{
    Process::fake([
        '*yt-dlp*' => function (PendingProcess $process) use ($metadata) {
            $command = (array) $process->command;

            if (in_array('--dump-single-json', $command, true)) {
                return Process::result(json_encode($metadata, JSON_THROW_ON_ERROR));
            }

            $output = $command[array_search('--output', $command, true) + 1];
            File::ensureDirectoryExists(dirname($output));
            file_put_contents(str_replace('%(ext)s', 'm4a', $output), 'downloaded audio');

            return Process::result();
        },
        '*ffmpeg*' => function (PendingProcess $process) use ($chunks) {
            $command = (array) $process->command;
            $pattern = end($command);

            File::ensureDirectoryExists(dirname($pattern));

            for ($i = 0; $i < $chunks; $i++) {
                file_put_contents(sprintf($pattern, $i), "audio chunk {$i}");
            }

            return Process::result();
        },
    ]);
}

/**
 * Faked transcription: what each chunk file says, by its position.
 *
 * @param  list<string>  $parts
 * @param  array<int, int>  $calls  incremented per chunk position transcribed
 */
function fakeTranscriber(array $parts, array &$calls = [], ?Closure $before = null): void
{
    Transcription::fake(function (TranscriptionPrompt $prompt) use ($parts, &$calls, $before) {
        assert($prompt->audio instanceof LocalAudio);
        preg_match('/chunk-(\d+)\.mp3$/', $prompt->audio->path, $matches);
        $position = (int) $matches[1];
        $calls[$position] = ($calls[$position] ?? 0) + 1;

        if ($before !== null) {
            $before($position, $calls[$position]);
        }

        return $parts[$position];
    })->preventStrayTranscriptions();
}

/**
 * @return array<string, mixed>
 */
function videoDigestOutput(): array
{
    return [
        'summary' => 'A talk on why lighter pages respect the reader.',
        'key_points' => ['Page weight is a choice', 'Attention is the real cost'],
        'suggested_tags' => ['web performance', 'talks', 'reading'],
        'content_type' => 'video',
        'estimated_minutes' => 4,
    ];
}

/**
 * Runs a worker until the queues are empty; by default the queues a
 * deployment's workers listen to (Processing steps and the media queue).
 */
function drainQueue(?string $queues = null): void
{
    $queues ??= 'default,'.config()->string('booksmart.media.queue');

    test()->artisan('queue:work', ['--queue' => $queues, '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();
}

function mediaDirectory(): string
{
    return config()->string('booksmart.media.path');
}

beforeEach(function () {
    config([
        'queue.default' => 'database',
        'booksmart.processing.backoff' => [0],
        'booksmart.media.path' => storage_path('framework/testing/media-'.getmypid()),
    ]);

    // Capture and the media extractor check the address through the guarded client first.
    Http::fake(['www.youtube.com/*' => Http::response('', 200, ['Content-Type' => 'text/html'])]);
});

afterEach(function () {
    File::deleteDirectory(mediaDirectory());
});

test('a video is transcribed chunk by chunk into one Transcript and processed to Ready', function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    $calls = [];
    fakeTranscriber(['So, why are pages so heavy?', 'Because every team adds one more script.', 'Set a budget and keep it.'], $calls);
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'video')
        ->where('bookmark.title', 'Designing for a slower web')
        ->where('bookmark.author', 'Field Notes Conference')
        ->where('bookmark.publishedAt', '2026-03-11')
        ->where('bookmark.language', 'en')
        ->where('bookmark.imageUrl', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg')
        ->where('content', 'So, why are pages so heavy? Because every team adds one more script. Set a budget and keep it.')
        ->where('digest.summary', 'A talk on why lighter pages respect the reader.')
        // The listening time comes from the recording's 25 minutes, not from the model's guess.
        ->where('digest.estimatedMinutes', 25)
    );

    expect($calls)->toBe([0 => 1, 1 => 1, 2 => 1])
        ->and(File::isDirectory(mediaDirectory()) ? File::allFiles(mediaDirectory()) : [])->toBe([]);
    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt) => $prompt->language === 'en');
    DigestAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Because every team adds one more script.'));
});

test('downloading and transcribing run on the media queue, apart from the Processing steps', function () {
    fakeMediaTools(recordingMetadata(), chunks: 2);
    $calls = [];
    fakeTranscriber(['First half.', 'Second half.'], $calls);
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue('default');

    // A worker of the default queue never picks up the hour-long download.
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'extracting'));
    Process::assertDidntRun(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'ffmpeg'));

    // The media worker downloads, splits and transcribes every chunk.
    drainQueue('media');
    expect($calls)->toBe([0 => 1, 1 => 1]);

    drainQueue('default');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', 'First half. Second half.')
    );
});

test("each chunk's transcription is Usage of the Extracting step, next to the Enrichment call", function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    fakeTranscriber(['So, why are pages so heavy?', 'Because every team adds one more script.', 'Set a budget and keep it.']);
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $this->post(route('bookmarks.store'), ['url' => VIDEO_URL]);
    drainQueue();

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->has('steps', 3)
        ->where('steps.0.step', 'enriching')
        ->where('steps.0.calls', 1)
        ->where('steps.1.step', 'extracting')
        ->where('steps.1.calls', 3)
        ->where('steps.2.step', 'indexing')
    );
});

test('a recording longer than the maximum duration fails before anything is downloaded', function () {
    config(['booksmart.media.max_duration_seconds' => 3 * 3600]);
    fakeMediaTools(recordingMetadata(['duration' => 4 * 3600 + 20 * 60]), chunks: 25);
    Transcription::fake()->preventStrayTranscriptions();
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'The recording is 4 h 20 min long; Booksmart transcribes recordings up to 3 h.')
    );

    Process::assertRanTimes(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'yt-dlp'), 1);
    Process::assertDidntRun(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'ffmpeg'));
    Transcription::assertNothingGenerated();
});

test('a chunk that cannot be transcribed fails the Bookmark at Extracting and the audio is deleted', function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    $calls = [];
    fakeTranscriber(['One.', 'Two.', 'Three.'], $calls, function (int $position) {
        if ($position === 1) {
            throw new RuntimeException('provider down');
        }
    });
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'Part of the recording could not be transcribed. Try again later.')
        ->where('content', null)
    );

    expect($calls[1])->toBe(3) // the chunk's own tries (booksmart.processing.tries)
        ->and(File::isDirectory(mediaDirectory()) ? File::allFiles(mediaDirectory()) : [])->toBe([]);
    DigestAgent::assertNeverPrompted();
});

test('retrying a Bookmark whose transcription failed transcribes only the missing chunks', function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    $providerDown = true;
    $calls = [];
    fakeTranscriber(['One.', 'Two.', 'Three.'], $calls, function (int $position) use (&$providerDown) {
        if ($position === 1 && $providerDown) {
            throw new RuntimeException('provider down');
        }
    });
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = (string) $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'failed'));

    $providerDown = false;
    $this->post(route('bookmarks.retry', basename($show)))->assertRedirect($show);
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', 'One. Two. Three.')
    );
    // Chunks 1 and 3 were transcribed once; chunk 2 three times, then once more on retry.
    expect($calls)->toBe([0 => 1, 1 => 4, 2 => 1]);
});

test('a chunk that fails once is retried on its own', function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    $calls = [];
    fakeTranscriber(['One.', 'Two.', 'Three.'], $calls, function (int $position, int $attempt) {
        if ($position === 1 && $attempt === 1) {
            throw new RuntimeException('rate limited');
        }
    });
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', 'One. Two. Three.')
    );
    expect($calls)->toBe([0 => 1, 1 => 2, 2 => 1]);
});

test('an interrupted Extraction resumes by transcribing only the chunks still missing', function () {
    fakeMediaTools(recordingMetadata(), chunks: 3);
    $calls = [];
    fakeTranscriber(['One.', 'Two.', 'Three.'], $calls);
    DigestAgent::fake([videoDigestOutput()])->preventStrayPrompts();
    $user = User::factory()->create();
    $this->actingAs($user);

    $show = (string) $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');

    // The worker stops after Extraction started, the download and the first chunk ...
    $this->artisan('queue:work', ['--max-jobs' => 3, '--sleep' => 0, '--memory' => 1024, '--stop-when-empty' => true])->assertSuccessful();
    // ... and the rest of the queue is lost; the Extraction step is delivered again.
    app('queue')->connection('database')->clear('default');
    event(new BookmarkCaptured(basename($show), (string) $user->current_workspace_id, VIDEO_URL));
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', 'One. Two. Three.')
    );
    expect($calls)->toBe([0 => 1, 1 => 1, 2 => 1]);
});

test('a live stream is refused with a clear reason', function () {
    fakeMediaTools(recordingMetadata(['is_live' => true, 'live_status' => 'is_live', 'duration' => null]), chunks: 1);
    Transcription::fake()->preventStrayTranscriptions();
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failureReason', 'Live streams cannot be transcribed. Save the recording once the stream has ended.')
    );
});

test("a Workspace's own transcription key transcribes its recordings", function () {
    config(['booksmart.transcription.provider' => 'groq']);
    fakeMediaTools(recordingMetadata(), chunks: 2);
    $used = [];
    Transcription::fake(function (TranscriptionPrompt $prompt) use (&$used) {
        $used[] = [$prompt->provider->driver(), $prompt->provider->providerCredentials()['key'] ?? null];

        return 'Said.';
    })->preventStrayTranscriptions();
    DigestAgent::fake([videoDigestOutput()]);
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'groq'), ['key' => 'gsk-workspace-key']);

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe([['groq', 'gsk-workspace-key'], ['groq', 'gsk-workspace-key']]);
});

test('on the SaaS a Workspace without transcription Provider Credentials fails at Extracting with a clear reason', function () {
    config(['booksmart.edition' => 'saas', 'booksmart.transcription.provider' => 'groq']);
    fakeMediaTools(recordingMetadata(), chunks: 2);
    Transcription::fake()->preventStrayTranscriptions();
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'This Workspace has no Provider Credentials for transcription. An Owner can add a Groq or OpenAI key in Settings → AI providers.')
    );
    Transcription::assertNothingGenerated();
});

test("a Plugin's Transcriber transcribes the recordings of the Workspaces that enabled it", function () {
    fakeMediaTools(recordingMetadata(), chunks: 2);
    Transcription::fake()->preventStrayTranscriptions();
    DigestAgent::fake([videoDigestOutput()]);
    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);

    $show = $this->post(route('bookmarks.store'), ['url' => VIDEO_URL])->headers->get('Location');
    drainQueue();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('content', 'Heard by the fixture Plugin. Heard by the fixture Plugin.')
    );
    Transcription::assertNothingGenerated();
});
