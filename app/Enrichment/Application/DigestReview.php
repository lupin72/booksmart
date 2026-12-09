<?php

namespace App\Enrichment\Application;

/**
 * What the output Guardrails found in a Digest: why it cannot be used (if
 * so) and the reasons to Flag the Bookmark.
 */
final readonly class DigestReview
{
    /**
     * @param  list<string>  $flagReasons
     */
    public function __construct(
        public ?string $invalidReason,
        public array $flagReasons,
    ) {}

    public function isInvalid(): bool
    {
        return $this->invalidReason !== null;
    }
}
