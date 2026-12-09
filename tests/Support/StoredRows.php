<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * What the database still holds about a Bookmark or a Workspace, for hard
 * delete tests. Tables are found by their bookmark_id / workspace_id column,
 * so tables added by later tickets are covered without changing the tests.
 */
final class StoredRows
{
    /**
     * Rows that still point at the Bookmark, counted by table (empty tables left out).
     *
     * @return array<string, int>
     */
    public static function ofBookmark(string $bookmarkId): array
    {
        $left = ['bookmarks' => DB::table('bookmarks')->where('id', $bookmarkId)->count()];

        foreach (self::tablesWith('bookmark_id') as $table) {
            $left[$table] = DB::table($table)->where('bookmark_id', $bookmarkId)->count();
        }

        return array_filter($left);
    }

    /**
     * Rows that still point at the Workspace, counted by table (empty tables left out).
     *
     * @return array<string, int>
     */
    public static function ofWorkspace(string $workspaceId): array
    {
        $left = [
            'workspaces' => DB::table('workspaces')->where('id', $workspaceId)->count(),
            'users.current_workspace_id' => DB::table('users')->where('current_workspace_id', $workspaceId)->count(),
        ];

        foreach (self::tablesWith('workspace_id') as $table) {
            $left[$table] = DB::table($table)->where('workspace_id', $workspaceId)->count();
        }

        return array_filter($left);
    }

    /**
     * @return list<string>
     */
    private static function tablesWith(string $column): array
    {
        /** @var list<string> */
        return DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('column_name', $column)
            ->orderBy('table_name')
            ->pluck('table_name')
            ->all();
    }
}
