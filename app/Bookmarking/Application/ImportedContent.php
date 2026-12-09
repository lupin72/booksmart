<?php

namespace App\Bookmarking\Application;

/**
 * Keeps the Content an Import's Source gave for an entry (`SourceEntry::$providedContent`)
 * as the new Bookmark's Provided Content, so Extraction reads it instead of
 * fetching. Implemented by Ingestion, which owns Provided Content.
 */
interface ImportedContent
{
    /**
     * @return bool false when the content was refused (e.g. over the size
     *              limit): the Bookmark is then Captured by its URL alone
     */
    public function fits(string $html): bool;

    public function keep(string $workspaceId, string $bookmarkId, string $html): void;
}
