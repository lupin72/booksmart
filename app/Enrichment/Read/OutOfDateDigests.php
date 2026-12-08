<?php

namespace App\Enrichment\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Read side: the Bookmarks of a Workspace whose Digest was produced by an
 * older version of the Template for its Content Type.
 */
final readonly class OutOfDateDigests
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<string>
     */
    public function bookmarkIds(WorkspaceId $workspaceId): array
    {
        /** @var list<string> */
        return $this->query($workspaceId)->orderBy('digests.bookmark_id')->pluck('digests.bookmark_id')->all();
    }

    public function count(WorkspaceId $workspaceId): int
    {
        return $this->query($workspaceId)->count();
    }

    /**
     * The latest Template version for the Content Type, in the Workspace (null before any Template exists).
     */
    public function currentTemplateVersion(WorkspaceId $workspaceId, string $contentType): ?int
    {
        $version = $this->db->table('templates')
            ->where('workspace_id', $workspaceId->value)
            ->where('content_type', $contentType)
            ->max('version');

        return is_numeric($version) ? (int) $version : null;
    }

    private function query(WorkspaceId $workspaceId): Builder
    {
        $current = $this->db->table('templates')
            ->where('workspace_id', $workspaceId->value)
            ->groupBy('content_type')
            ->select('content_type', $this->db->raw('max(version) as version'));

        return $this->db->table('digests')
            ->joinSub($current, 'current_templates', fn (JoinClause $join) => $join->on('current_templates.content_type', '=', 'digests.template_content_type'))
            ->where('digests.workspace_id', $workspaceId->value)
            ->whereColumn('digests.template_version', '<', 'current_templates.version');
    }
}
