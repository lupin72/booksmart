<?php

namespace App\Enrichment\Domain;

use Booksmart\Contracts\ContentType;

/**
 * The Workspace's Templates (one per Content Type, versioned, seeded from the
 * defaults) and its Workspace Language.
 */
interface Templates
{
    /**
     * The latest version of the Workspace's Template for the Content Type.
     */
    public function current(string $workspaceId, ContentType $contentType): Template;

    /**
     * The latest version of every Template of the Workspace, in Content Type order.
     *
     * @return list<Template>
     */
    public function all(string $workspaceId): array;

    /**
     * Store a new version of a Template.
     */
    public function add(string $workspaceId, Template $template): void;

    /**
     * The language every Digest of the Workspace is written in (ISO 639-1).
     */
    public function workspaceLanguage(string $workspaceId): string;

    public function changeWorkspaceLanguage(string $workspaceId, string $language): void;
}
