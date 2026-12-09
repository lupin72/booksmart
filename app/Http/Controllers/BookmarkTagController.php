<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\TagBookmark;
use App\Bookmarking\Application\UntagBookmark;
use App\Identity\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A Member adds, confirms or removes a Bookmark's tags. Added and confirmed
 * tags become User Tags.
 */
class BookmarkTagController extends Controller
{
    public function store(Request $request, string $bookmark, CurrentWorkspace $workspace, TagBookmark $tagBookmark): RedirectResponse
    {
        $request->validate(['tag' => ['required', 'string', 'max:64']]);

        try {
            $tagBookmark->handle($workspace->id(), $bookmark, $request->string('tag')->toString());
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['tag' => 'Enter a tag.']);
        }

        return to_route('bookmarks.show', $bookmark);
    }

    public function destroy(string $bookmark, string $tag, CurrentWorkspace $workspace, UntagBookmark $untagBookmark): RedirectResponse
    {
        try {
            $untagBookmark->handle($workspace->id(), $bookmark, $tag);
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        }

        return to_route('bookmarks.show', $bookmark);
    }
}
