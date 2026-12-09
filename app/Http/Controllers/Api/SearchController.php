<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Search\Read\SearchBookmarks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API: hybrid Search of the API Token's Workspace.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, SearchBookmarks $search): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:500']]);

        $query = trim($request->string('q')->toString());

        return response()->json([
            'query' => $query,
            'data' => $search->search($workspace->id(), $query),
        ]);
    }
}
