<?php

namespace App\Ingestion\Application;

use App\Ingestion\Infrastructure\ProvidedContents;

/**
 * Keeps the Provided Content a client sent with a Capture, so Extraction
 * reads it instead of fetching the URL. It is held to the same size limit as
 * a fetched page, and Extraction reduces it to readable text the same way.
 */
final readonly class KeepProvidedContent
{
    public function __construct(private ProvidedContents $contents) {}

    /**
     * @throws ProvidedContentTooLarge
     */
    public function check(string $html): void
    {
        $maxBytes = config()->integer('booksmart.fetch.max_bytes');

        if (strlen($html) > $maxBytes) {
            throw new ProvidedContentTooLarge($maxBytes);
        }
    }

    /**
     * @throws ProvidedContentTooLarge
     */
    public function handle(string $workspaceId, string $bookmarkId, string $html): void
    {
        $this->check($html);

        $this->contents->put($workspaceId, $bookmarkId, $html);
    }
}
