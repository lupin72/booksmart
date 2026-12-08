<?php

namespace App\Enrichment\Infrastructure;

use App\Enrichment\Domain\Digest;
use App\Enrichment\Domain\Template;
use Illuminate\Database\ConnectionInterface;

/**
 * Writes a Bookmark's Digest, replacing the previous one, with the Template
 * (Content Type and version) that produced it.
 */
final readonly class DigestStore
{
    public function __construct(private ConnectionInterface $db) {}

    public function put(string $workspaceId, string $bookmarkId, Digest $digest, string $language, Template $template): void
    {
        $now = now();

        $this->db->table('digests')->upsert([[
            'bookmark_id' => $bookmarkId,
            'workspace_id' => $workspaceId,
            'summary' => $digest->summary,
            'key_points' => json_encode($digest->keyPoints, JSON_THROW_ON_ERROR),
            'suggested_tags' => json_encode($digest->suggestedTags, JSON_THROW_ON_ERROR),
            'content_type' => $digest->contentType->value,
            'estimated_minutes' => $digest->estimatedMinutes,
            'language' => $language,
            'template_content_type' => $template->contentType->value,
            'template_version' => $template->version,
            'custom_fields' => json_encode($digest->customFields, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['bookmark_id'], ['summary', 'key_points', 'suggested_tags', 'content_type', 'estimated_minutes', 'language', 'template_content_type', 'template_version', 'custom_fields', 'updated_at']);
    }
}
