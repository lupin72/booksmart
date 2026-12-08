<?php

namespace Booksmart\Contracts\Ingestion;

/**
 * Turns audio into the text said in it. The core splits a recording into
 * ~10-minute audio chunks and asks the Transcriber for each one in parallel,
 * then stitches the answers, in order, into the Bookmark's Transcript.
 *
 * The core binds its own implementation (the Laravel AI SDK, with Groq or
 * OpenAI). A Plugin replaces it by binding its own in its service provider:
 *
 *     $this->app->bind(Transcriber::class, LocalWhisperTranscriber::class);
 */
interface Transcriber
{
    /**
     * Throw any exception when the audio cannot be transcribed: the chunk is
     * retried a few times, then the Bookmark fails at Extracting.
     *
     * @param  string  $audioPath  absolute path of a local audio file (mono mp3, at most ~10 minutes)
     * @param  ?string  $language  ISO 639-1 code of the spoken language, when known
     * @return string the text said in the audio
     */
    public function transcribe(string $audioPath, ?string $language = null): string;
}
