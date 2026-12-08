<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\ReprocessBookmark;
use App\Bookmarking\Application\RetryFailedStep;
use App\Bookmarking\Domain\InvalidProcessingTransition;
use App\Identity\CurrentWorkspace;
use Closure;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Retry a Failed Bookmark's step, or Reprocess a Bookmark from Extraction.
 */
class BookmarkProcessingController extends Controller
{
    public function retry(string $bookmark, CurrentWorkspace $workspace, RetryFailedStep $retry): RedirectResponse
    {
        return $this->attempt($bookmark, fn () => $retry->handle($workspace->id(), $bookmark));
    }

    public function reprocess(string $bookmark, CurrentWorkspace $workspace, ReprocessBookmark $reprocess): RedirectResponse
    {
        return $this->attempt($bookmark, fn () => $reprocess->handle($workspace->id(), $bookmark));
    }

    private function attempt(string $bookmark, Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidProcessingTransition $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return to_route('bookmarks.show', $bookmark);
    }
}
