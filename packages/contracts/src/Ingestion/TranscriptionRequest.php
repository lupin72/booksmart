<?php

namespace Booksmart\Contracts\Ingestion;

/**
 * One audio chunk of a Bookmark's recording to transcribe, and whose it is:
 * the Workspace decides which Provider Credentials and Plugin settings apply.
 */
final readonly class TranscriptionRequest
{
    /**
     * @param  string  $audioPath  absolute path of a local audio file (mono mp3, at most ~10 minutes)
     * @param  ?string  $language  ISO 639-1 code of the spoken language, when known
     */
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $audioPath,
        public ?string $language = null,
    ) {}
}
