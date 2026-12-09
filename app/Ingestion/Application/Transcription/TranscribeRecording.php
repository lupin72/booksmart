<?php

namespace App\Ingestion\Application\Transcription;

use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Domain\ProcessingStep;
use App\Ingestion\Infrastructure\Media\AudioChunks;
use App\Ingestion\Infrastructure\Media\AudioFiles;
use App\Ingestion\Infrastructure\Media\Duration;
use App\Ingestion\Infrastructure\Media\Ffmpeg;
use App\Ingestion\Infrastructure\Media\RecordingStore;
use App\Ingestion\Infrastructure\Media\YtDlp;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Throwable;

/**
 * Part of the Extraction step of a video or audio Bookmark (ADR-0012):
 * downloads the audio, splits it into ~10-minute chunks and transcribes the
 * chunks still missing in parallel, as a job batch. When the batch is done the
 * Extraction step runs again (TranscriptReady) to stitch the Transcript.
 */
final class TranscribeRecording implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Seconds the download and the split may take. */
    public int $timeout;

    public function __construct(
        public readonly string $bookmarkId,
        public readonly string $workspaceId,
        public readonly string $url,
        public readonly ?string $language,
    ) {
        $this->timeout = config()->integer('booksmart.media.download_timeout') * 2;
        $this->onQueue(config()->string('booksmart.media.queue'));
    }

    public function uniqueId(): string
    {
        return $this->bookmarkId;
    }

    public function handle(YtDlp $ytDlp, Ffmpeg $ffmpeg, AudioFiles $files, AudioChunks $chunks, RecordingStore $recordings, Config $config): void
    {
        if ($recordings->find($this->bookmarkId) === null) {
            return; // the Bookmark was deleted meanwhile
        }

        $directory = $files->freshDirectory($this->bookmarkId);
        $chunkSeconds = $config->integer('booksmart.media.chunk_seconds');

        try {
            $audio = $ytDlp->downloadAudio($this->url, $directory);
            $paths = $ffmpeg->split($audio, $directory, $chunkSeconds);
        } catch (ExtractionFailed $e) {
            self::failExtraction($this->bookmarkId, $e->getMessage());

            return;
        }

        // The download is gone once split; only the chunks are transcribed.
        @unlink($audio);

        if (count($paths) > (int) ceil($config->integer('booksmart.media.max_duration_seconds') / $chunkSeconds) + 1) {
            self::failExtraction($this->bookmarkId, 'The recording is longer than '.Duration::format($config->integer('booksmart.media.max_duration_seconds')).', the longest Booksmart transcribes.');

            return;
        }

        $chunks->expect($this->workspaceId, $this->bookmarkId, count($paths));

        $bookmarkId = $this->bookmarkId;
        $workspaceId = $this->workspaceId;
        $missing = $chunks->missing($bookmarkId);

        if ($missing === []) {
            $files->delete($bookmarkId);
            event(new TranscriptReady($bookmarkId, $workspaceId));

            return;
        }

        Bus::batch(array_map(
            fn (int $position) => new TranscribeAudioChunk($bookmarkId, $workspaceId, $position, $files->chunk($bookmarkId, $position), $this->language),
            $missing,
        ))
            ->name("Transcript of Bookmark {$bookmarkId}")
            ->onQueue($config->string('booksmart.media.queue'))
            ->then(static function () use ($bookmarkId, $workspaceId) {
                app(AudioFiles::class)->delete($bookmarkId);
                event(new TranscriptReady($bookmarkId, $workspaceId));
            })
            ->catch(static function (Batch $batch, ?Throwable $e) use ($bookmarkId) {
                self::failExtraction($bookmarkId, $e instanceof ExtractionFailed
                    ? $e->getMessage()
                    : 'Part of the recording could not be transcribed. Try again later.');
            })
            ->dispatch();
    }

    /**
     * Attempts before the download fails (config: booksmart.processing.tries).
     */
    public function tries(): int
    {
        return config()->integer('booksmart.processing.tries', 3);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        /** @var list<int> */
        return config()->array('booksmart.processing.backoff', [10, 60]);
    }

    public function failed(?Throwable $exception): void
    {
        self::failExtraction($this->bookmarkId, 'The audio of the recording could not be downloaded. Try again later.');
    }

    /**
     * Fail the Bookmark at Extracting and delete its audio.
     */
    public static function failExtraction(string $bookmarkId, string $reason): void
    {
        app(AudioFiles::class)->delete($bookmarkId);
        app(ProcessingSteps::class)->fail($bookmarkId, ProcessingStep::Extracting, $reason);
    }
}
