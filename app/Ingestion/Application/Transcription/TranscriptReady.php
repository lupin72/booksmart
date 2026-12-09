<?php

namespace App\Ingestion\Application\Transcription;

use Booksmart\Contracts\Events\BookmarkEvent;

/**
 * Every audio chunk of the Bookmark's recording has its Transcript: the
 * Extraction step runs again to stitch them and complete. Internal to
 * Ingestion, not a public event.
 */
final readonly class TranscriptReady implements BookmarkEvent
{
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
    ) {}
}
