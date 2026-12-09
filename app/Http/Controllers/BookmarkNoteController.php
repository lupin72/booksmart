<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\EditNote;
use App\Identity\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A Member adds, changes or clears (blank text) a Bookmark's Note.
 */
class BookmarkNoteController extends Controller
{
    public const int MAX_LENGTH = 20000;

    public function __invoke(Request $request, string $bookmark, CurrentWorkspace $workspace, EditNote $editNote): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:'.self::MAX_LENGTH]]);

        try {
            $editNote->handle($workspace->id(), $bookmark, $request->string('note')->toString());
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        }

        return back();
    }
}
