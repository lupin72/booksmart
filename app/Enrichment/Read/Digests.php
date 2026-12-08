<?php

namespace App\Enrichment\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side: a Bookmark's Digest, for its detail page.
 */
final readonly class Digests
{
    public function __construct(
        private ConnectionInterface $db,
        private OutOfDateDigests $outOfDate,
    ) {}

    /**
     * Null when there is no Digest yet or the Bookmark belongs to another Workspace.
     */
    public function find(WorkspaceId $workspaceId, string $bookmarkId): ?DigestView
    {
        if (! str($bookmarkId)->isUuid()) {
            return null;
        }

        /** @var object{summary: string, key_points: string, suggested_tags: string, content_type: string, estimated_minutes: int, language: string, template_version: int, template_content_type: ?string, custom_fields: string}|null $row */
        $row = $this->db->table('digests')
            ->where('workspace_id', $workspaceId->value)
            ->where('bookmark_id', $bookmarkId)
            ->first(['summary', 'key_points', 'suggested_tags', 'content_type', 'estimated_minutes', 'language', 'template_version', 'template_content_type', 'custom_fields']);

        if ($row === null) {
            return null;
        }

        /** @var list<string> $keyPoints */
        $keyPoints = json_decode($row->key_points, true, flags: JSON_THROW_ON_ERROR);
        /** @var list<string> $suggestedTags */
        $suggestedTags = json_decode($row->suggested_tags, true, flags: JSON_THROW_ON_ERROR);
        /** @var list<array{name: string, type: string, value: string|list<string>}> $customFields */
        $customFields = json_decode($row->custom_fields, true, flags: JSON_THROW_ON_ERROR);

        $templateVersion = (int) $row->template_version;
        $currentTemplateVersion = $this->outOfDate->currentTemplateVersion($workspaceId, $row->template_content_type ?? $row->content_type) ?? $templateVersion;

        return new DigestView(
            summary: $row->summary,
            keyPoints: $keyPoints,
            suggestedTags: $suggestedTags,
            contentType: $row->content_type,
            estimatedMinutes: (int) $row->estimated_minutes,
            language: $row->language,
            templateVersion: $templateVersion,
            customFields: $customFields,
            currentTemplateVersion: $currentTemplateVersion,
            outOfDate: $templateVersion < $currentTemplateVersion,
        );
    }
}
