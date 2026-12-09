<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Ingestion\Transcriber;
use Booksmart\Contracts\Ingestion\TranscriptionRequest;

/**
 * Hears the same sentence in every audio chunk.
 */
final readonly class FixtureTranscriber implements Transcriber
{
    public function transcribe(TranscriptionRequest $request): string
    {
        return 'Heard by the fixture Plugin.';
    }
}
