<?php

namespace App\Enrichment\Infrastructure;

use App\Enrichment\Domain\Template;
use Booksmart\Contracts\ContentType;

/**
 * The Templates every Workspace starts with (version 1).
 */
final class DefaultTemplates
{
    public static function for(ContentType $contentType): Template
    {
        return new Template($contentType, 1, match ($contentType) {
            ContentType::Article => 'Write for someone deciding whether to read the article. The summary is 2-3 sentences on what it argues or explains. Key points are 3-6 short, concrete takeaways.',
            ContentType::Pdf => 'Write for someone deciding whether to read the document. The summary is 2-3 sentences on its purpose and conclusions. Key points are 3-6 short, concrete takeaways.',
            ContentType::Video => 'Write for someone deciding whether to watch the recording. The summary is 2-3 sentences on what is said. Key points are 3-6 short, concrete takeaways.',
            ContentType::Post => 'Write for someone deciding whether the post matters to them. The summary is 1-2 sentences. Key points are 1-3 short takeaways.',
        });
    }
}
