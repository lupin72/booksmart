<?php

namespace App\Enrichment\Domain;

use Booksmart\Contracts\ContentType;

/**
 * Where Enrichment finds the Template (and the Workspace Language) to use.
 */
interface Templates
{
    public function current(string $workspaceId, ContentType $contentType): Template;

    /**
     * The language every Digest of the Workspace is written in (ISO 639-1).
     */
    public function workspaceLanguage(string $workspaceId): string;
}
