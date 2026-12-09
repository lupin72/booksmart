<?php

namespace App\Bookmarking\Read;

use Illuminate\Database\ConnectionInterface;

/**
 * Read side: the tags used in a Workspace, most used first.
 */
final readonly class WorkspaceTags
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<string>
     */
    public function of(string $workspaceId, int $limit = 100): array
    {
        /** @var list<string> $tags */
        $tags = $this->db->table('bookmark_tags')
            ->where('workspace_id', $workspaceId)
            ->groupBy('name')
            ->orderByRaw('count(*) desc')
            ->orderBy('name')
            ->limit($limit)
            ->pluck('name')
            ->all();

        return $tags;
    }

    /**
     * Every tag used in the Workspace, in alphabetical order.
     *
     * @return list<string>
     */
    public function alphabetical(string $workspaceId): array
    {
        /** @var list<string> $tags */
        $tags = $this->db->table('bookmark_tags')
            ->where('workspace_id', $workspaceId)
            ->distinct()
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return $tags;
    }
}
