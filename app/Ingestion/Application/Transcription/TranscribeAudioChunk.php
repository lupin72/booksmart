<?php

namespace App\Ingestion\Application\Transcription;

use App\Ingestion\Infrastructure\Media\AudioChunks;
use Booksmart\Contracts\Ingestion\Transcriber;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Transcribes one audio chunk of a recording, in a batch with the others.
 * A chunk that already has its Transcript (or whose Bookmark was deleted) is skipped. Retried on its own;
 * once its tries are used up the batch fails the Bookmark at Extracting.
 */
final class TranscribeAudioChunk implements ShouldQueue
{
    use Batchable;
    use Queueable;

    /** Seconds one transcription may take. */
    public int $timeout;

    public function __construct(
        public readonly string $bookmarkId,
        public readonly int $position,
        public readonly string $audioPath,
        public readonly ?string $language,
    ) {
        $this->timeout = config()->integer('booksmart.transcription.timeout') + 30;
        $this->onQueue(config()->string('booksmart.media.queue'));
    }

    public function handle(Transcriber $transcriber, AudioChunks $chunks): void
    {
        if ($this->batch()?->cancelled() === true || ! $chunks->awaitsTranscript($this->bookmarkId, $this->position)) {
            return;
        }

        $chunks->record($this->bookmarkId, $this->position, $transcriber->transcribe($this->audioPath, $this->language));
    }

    /**
     * Attempts before the chunk fails (config: booksmart.processing.tries).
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
}
