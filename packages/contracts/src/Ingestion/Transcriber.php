<?php

namespace Booksmart\Contracts\Ingestion;

/**
 * Turns audio into the text said in it. The core splits a recording into
 * ~10-minute audio chunks and asks the Transcriber for each one in parallel,
 * then stitches the answers, in order, into the Bookmark's Transcript.
 *
 * The core has its own implementation (the Laravel AI SDK, with Groq or
 * OpenAI, paid by the Workspace's Provider Credentials when it has them). A
 * Plugin offers another one by declaring it in its `Plugins\Extensions`;
 * it then transcribes the recordings of every Workspace that enables the
 * Plugin.
 */
interface Transcriber
{
    /**
     * Throw ExtractionFailed when retrying cannot help (the Bookmark fails at
     * Extracting with its message); any other exception retries the chunk a
     * few times before the Bookmark fails at Extracting.
     *
     * @return string the text said in the audio
     *
     * @throws ExtractionFailed
     */
    public function transcribe(TranscriptionRequest $request): string;
}
