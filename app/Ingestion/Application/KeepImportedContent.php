<?php

namespace App\Ingestion\Application;

use App\Bookmarking\Application\ImportedContent;

/**
 * Keeps an Import entry's Content as Provided Content, held to the same size
 * limit as the Provided Content of a Capture.
 */
final readonly class KeepImportedContent implements ImportedContent
{
    public function __construct(private KeepProvidedContent $keep) {}

    public function fits(string $html): bool
    {
        try {
            $this->keep->check($html);
        } catch (ProvidedContentTooLarge) {
            return false;
        }

        return true;
    }

    public function keep(string $workspaceId, string $bookmarkId, string $html): void
    {
        $this->keep->handle($workspaceId, $bookmarkId, $html);
    }
}
