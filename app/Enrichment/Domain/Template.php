<?php

namespace App\Enrichment\Domain;

use Booksmart\Contracts\ContentType;

/**
 * A Workspace's instructions for Enrichment of one Content Type, at one version.
 */
final readonly class Template
{
    public function __construct(
        public ContentType $contentType,
        public int $version,
        public string $instructions,
    ) {}
}
