<?php

namespace App\Enrichment\Application;

/**
 * The Content after the input Guardrails, and the reasons they gave to Flag the Bookmark.
 */
final readonly class ScreenedContent
{
    /**
     * @param  list<string>  $flagReasons
     */
    public function __construct(
        public string $content,
        public array $flagReasons,
    ) {}
}
