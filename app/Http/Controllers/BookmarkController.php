<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\CaptureBookmark;
use App\Bookmarking\Domain\InvalidUrl;
use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Read\BookmarkDetails;
use App\Bookmarking\Read\BookmarkFilters;
use App\Bookmarking\Read\BookmarkList;
use App\Bookmarking\Read\WorkspaceTags;
use App\Enrichment\Read\Digests;
use App\Http\Requests\CaptureBookmarkRequest;
use App\Identity\CurrentWorkspace;
use App\Ingestion\Read\Contents;
use App\Ingestion\Read\Originals;
use Booksmart\Contracts\ContentType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class BookmarkController extends Controller
{
    public function index(Request $request, CurrentWorkspace $workspace, BookmarkList $bookmarks, WorkspaceTags $tags): Response
    {
        $filters = BookmarkFilters::fromInput($request->query());

        return Inertia::render('bookmarks/index', [
            'bookmarks' => $bookmarks->inWorkspace($workspace->id(), $filters),
            'filters' => $filters->toArray(),
            'filterChoices' => [
                'tags' => $tags->alphabetical($workspace->id()->value),
                'types' => array_column(ContentType::cases(), 'value'),
                'states' => array_column(ProcessingState::cases(), 'value'),
            ],
        ]);
    }

    public function store(CaptureBookmarkRequest $request, CurrentWorkspace $workspace, CaptureBookmark $capture): RedirectResponse
    {
        try {
            $result = $capture->handle($workspace->id(), $request->string('url')->toString());
        } catch (InvalidUrl) {
            throw ValidationException::withMessages(['url' => 'Enter a web address starting with http:// or https://.']);
        }

        return to_route('bookmarks.show', $result->bookmarkId->value)
            ->with('status', $result->alreadyCaptured ? 'already-captured' : null);
    }

    public function show(string $bookmark, CurrentWorkspace $workspace, BookmarkDetails $details, Contents $contents, Digests $digests, Originals $originals): Response
    {
        $workspaceId = $workspace->id();

        return Inertia::render('bookmarks/show', [
            'bookmark' => $details->find($workspaceId, $bookmark) ?? throw new NotFoundHttpException,
            'content' => $contents->find($workspaceId, $bookmark),
            'original' => $originals->find($workspaceId, $bookmark),
            'digest' => $digests->find($workspaceId, $bookmark),
            'status' => session('status'),
        ]);
    }
}
