<?php

namespace App\Bookmarking\Read;

use App\Identity\Domain\WorkspaceId;
use Illuminate\Database\ConnectionInterface;

/**
 * @internal tags of several Bookmarks in one query, for the read models of this context
 */
final class BookmarkTags
{
    /**
     * @param  list<string>  $bookmarkIds
     * @return array<string, list<string>> tag names keyed by Bookmark id
     */
    public static function of(ConnectionInterface $db, WorkspaceId $workspaceId, array $bookmarkIds): array
    {
        if ($bookmarkIds === []) {
            return [];
        }

        $tags = [];

        /** @var object{bookmark_id: string, name: string} $row */
        foreach ($db->table('bookmark_tags')
            ->where('workspace_id', $workspaceId->value)
            ->whereIn('bookmark_id', $bookmarkIds)
            ->orderBy('name')
            ->get(['bookmark_id', 'name']) as $row) {
            $tags[$row->bookmark_id][] = $row->name;
        }

        return $tags;
    }
}
