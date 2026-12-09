<?php

namespace Booksmart\Contracts\Sources;

/**
 * One Bookmark found in a Source file.
 */
final readonly class SourceEntry
{
    /**
     * @param  string  $url  the address to Capture
     * @param  list<string>  $tags  tags the file gives it; they become User Tags
     * @param  ?bool  $read  whether the file marks it read (true), unread (false), or says nothing (null)
     * @param  ?string  $providedContent  (since 1.2) the entry's Content as HTML, when the file holds it
     *                                    (e.g. a post's text in a data archive): kept as the Bookmark's
     *                                    Provided Content, so Extraction can read it instead of fetching the URL
     */
    public function __construct(
        public string $url,
        public array $tags = [],
        public ?bool $read = null,
        public ?string $providedContent = null,
    ) {}
}
