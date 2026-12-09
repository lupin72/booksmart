<?php

namespace App\Http\Controllers;

use App\Identity\CurrentWorkspace;
use App\Search\Read\SearchBookmarks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SearchController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, SearchBookmarks $search): Response
    {
        $query = mb_substr(trim($request->string('q')->toString()), 0, 500);

        return Inertia::render('search', [
            'query' => $query,
            'results' => $search->search($workspace->id(), $query),
        ]);
    }
}
