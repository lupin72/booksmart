<?php

namespace App\Http\Controllers;

use App\Bookmarking\Read\BookmarkFilters;
use App\Bookmarking\Read\BookmarkList;
use App\Bookmarking\Read\WorkspaceTags;
use App\Identity\CurrentWorkspace;
use App\Search\Read\SearchBookmarks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Search of the current Workspace, optionally narrowed by the Bookmark
 * list's filters (tag, Content Type, favourite, read state, Processing state).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, SearchBookmarks $search, BookmarkList $bookmarks, WorkspaceTags $tags): Response
    {
        $query = mb_substr(trim($request->string('q')->toString()), 0, 500);
        $workspaceId = $workspace->id();
        $filters = BookmarkFilters::fromInput($request->query());

        return Inertia::render('search', [
            'query' => $query,
            'results' => $search->search(
                $workspaceId,
                $query,
                $filters->any() ? fn (array $ids) => $bookmarks->narrow($workspaceId, $filters, $ids) : null,
            ),
            'filters' => $filters->toArray(),
            'filterChoices' => BookmarkFilters::choices($tags->alphabetical($workspaceId->value)),
        ]);
    }
}
