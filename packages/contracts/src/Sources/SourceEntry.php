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
     */
    public function __construct(
        public string $url,
        public array $tags = [],
        public ?bool $read = null,
    ) {}
}
