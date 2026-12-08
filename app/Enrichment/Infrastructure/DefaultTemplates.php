<?php

namespace App\Enrichment\Infrastructure;

use App\Enrichment\Domain\Template;
use App\Enrichment\Domain\Templates;
use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The seeded default Template (version 1) for every Workspace and the
 * Workspace Language from configuration, until Workspaces edit their own.
 */
final readonly class DefaultTemplates implements Templates
{
    public function __construct(private Config $config) {}

    public function current(string $workspaceId, ContentType $contentType): Template
    {
        return new Template($contentType, 1, match ($contentType) {
            ContentType::Article => 'Write for someone deciding whether to read the article. The summary is 2-3 sentences on what it argues or explains. Key points are 3-6 short, concrete takeaways.',
            ContentType::Pdf => 'Write for someone deciding whether to read the document. The summary is 2-3 sentences on its purpose and conclusions. Key points are 3-6 short, concrete takeaways.',
            ContentType::Video => 'Write for someone deciding whether to watch the recording. The summary is 2-3 sentences on what is said. Key points are 3-6 short, concrete takeaways.',
            ContentType::Post => 'Write for someone deciding whether the post matters to them. The summary is 1-2 sentences. Key points are 1-3 short takeaways.',
        });
    }

    public function workspaceLanguage(string $workspaceId): string
    {
        return $this->config->string('booksmart.enrichment.language', 'en');
    }
}
