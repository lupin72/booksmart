<?php

namespace Booksmart\Contracts\Ingestion;

use Booksmart\Contracts\Http\FetchFailed;

/**
 * Turns a Bookmark's URL into Content and metadata (Extraction).
 *
 * Declare an implementation in your Plugin's `Plugins\Extensions`
 * (`contentExtractors: [MyExtractor::class]`). It is asked only for the
 * Bookmarks of Workspaces that enabled the Plugin.
 *
 * Extractors are asked in descending `priority()` order and the first one
 * that `claims()` the URL extracts it. The core's generic article extractor
 * has priority 0 and claims every http(s) URL, so give yours a positive
 * priority to handle a site before it. Fetch through
 * `Booksmart\Contracts\Http\GuardedHttpClient`, never directly.
 */
interface ContentExtractor
{
    public function priority(): int;

    public function claims(ExtractionRequest $request): bool;

    /**
     * @throws ExtractionFailed when the URL yields no usable Content (the reason is shown to the Member)
     * @throws FetchFailed when fetching was refused or failed
     */
    public function extract(ExtractionRequest $request): ExtractedContent;
}
