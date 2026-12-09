<?php

use App\Bookmarking\Application\BookmarkProcessingChanged;
use App\Bookmarking\Application\ContinueImport;
use App\Ingestion\Application\Transcription\TranscribeAudioChunk;
use App\Ingestion\Application\Transcription\TranscribeRecording;

/**
 * Horizon kills a job that runs past its supervisor's timeout, and Redis hands
 * a job to a second worker once its connection's retry_after has passed. Each
 * queue's supervisor must therefore outlast its longest job and give up before
 * the job is handed out again (https://laravel.com/docs/queues#job-expirations-and-timeouts).
 *
 * @return array{timeout: int, retry_after: int}
 */
function supervisorFor(string $queue): array
{
    /** @var array<string, array{connection: string, queue: list<string>, timeout: int}> $supervisors */
    $supervisors = config()->array('horizon.defaults');

    foreach ($supervisors as $supervisor) {
        if (in_array($queue, $supervisor['queue'], true)) {
            return [
                'timeout' => $supervisor['timeout'],
                'retry_after' => config()->integer("queue.connections.{$supervisor['connection']}.retry_after"),
            ];
        }
    }

    throw new RuntimeException("No Horizon supervisor serves the [{$queue}] queue.");
}

test('the media queue has a supervisor that outlasts a full download and every chunk transcription', function () {
    $supervisor = supervisorFor(config()->string('booksmart.media.queue'));
    $download = new TranscribeRecording('bookmark', 'workspace', 'https://example.com/talk.mp3', 'en');
    $chunk = new TranscribeAudioChunk('bookmark', 'workspace', 0, '/tmp/chunk-0.mp3', 'en');

    expect($supervisor['timeout'])->toBeGreaterThanOrEqual(max($download->timeout, $chunk->timeout))
        ->and($supervisor['retry_after'])->toBeGreaterThan($supervisor['timeout']);
});

test('the Processing steps queue gives up on a job before Redis hands it to another worker', function () {
    $supervisor = supervisorFor('default');

    // Enrichment through the Claude Code CLI or over-long Content takes minutes, not seconds.
    expect($supervisor['timeout'])->toBeGreaterThanOrEqual(300)
        ->and($supervisor['retry_after'])->toBeGreaterThan($supervisor['timeout']);
});

test('Imports run from a queue Horizon serves, with time for a whole batch of entries', function () {
    $supervisor = supervisorFor(config()->string('booksmart.imports.queue'));

    expect($supervisor['timeout'])->toBeGreaterThanOrEqual((new ContinueImport('import'))->timeout)
        ->and($supervisor['retry_after'])->toBeGreaterThan($supervisor['timeout']);
});

test('live Processing progress is broadcast from a queue Horizon serves', function () {
    $broadcast = new BookmarkProcessingChanged('workspace', 'bookmark', 'ready');

    expect(supervisorFor($broadcast->broadcastQueue()))->toBeArray();
});
