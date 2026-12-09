<?php

namespace App\Http\Controllers\Api;

use App\Bookmarking\Read\BookmarkFilters;
use App\Bookmarking\Read\BookmarkList;
use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Search\Read\SearchBookmarks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API: hybrid Search of the API Token's Workspace, optionally narrowed by
 * the Bookmark list's filters (tag, type, favourite, read, state).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, SearchBookmarks $search, BookmarkList $bookmarks): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:500']]);

        $query = trim($request->string('q')->toString());
        $workspaceId = $workspace->id();
        $filters = BookmarkFilters::fromInput($request->query());

        return response()->json([
            'query' => $query,
            'data' => $search->search(
                $workspaceId,
                $query,
                $filters->any() ? fn (array $ids) => $bookmarks->narrow($workspaceId, $filters, $ids) : null,
            ),
        ]);
    }
}
