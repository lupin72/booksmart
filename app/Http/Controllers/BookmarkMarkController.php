<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\MarkFavourite;
use App\Bookmarking\Application\MarkRead;
use App\Identity\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A Member marks a Bookmark as favourite or read, from the list or the
 * detail page, and undoes it. Each action returns to the page it came from.
 */
class BookmarkMarkController extends Controller
{
    public function favourite(string $bookmark, CurrentWorkspace $workspace, MarkFavourite $mark): RedirectResponse
    {
        return $this->mark(fn () => $mark->handle($workspace->id(), $bookmark, true));
    }

    public function unfavourite(string $bookmark, CurrentWorkspace $workspace, MarkFavourite $mark): RedirectResponse
    {
        return $this->mark(fn () => $mark->handle($workspace->id(), $bookmark, false));
    }

    public function read(string $bookmark, CurrentWorkspace $workspace, MarkRead $mark): RedirectResponse
    {
        return $this->mark(fn () => $mark->handle($workspace->id(), $bookmark, true));
    }

    public function unread(string $bookmark, CurrentWorkspace $workspace, MarkRead $mark): RedirectResponse
    {
        return $this->mark(fn () => $mark->handle($workspace->id(), $bookmark, false));
    }

    /**
     * @param  callable(): void  $change
     */
    private function mark(callable $change): RedirectResponse
    {
        try {
            $change();
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        }

        return back();
    }
}
