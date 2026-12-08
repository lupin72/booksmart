<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\CaptureBookmark;
use App\Bookmarking\Domain\InvalidUrl;
use App\Bookmarking\Read\BookmarkDetails;
use App\Bookmarking\Read\BookmarkList;
use App\Enrichment\Read\Digests;
use App\Http\Requests\CaptureBookmarkRequest;
use App\Identity\CurrentWorkspace;
use App\Ingestion\Read\Contents;
use App\Ingestion\Read\Originals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class BookmarkController extends Controller
{
    public function index(CurrentWorkspace $workspace, BookmarkList $bookmarks): Response
    {
        return Inertia::render('bookmarks/index', [
            'bookmarks' => $bookmarks->inWorkspace($workspace->id()),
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
