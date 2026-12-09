<?php

namespace App\Http\Controllers\Api;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\TagBookmark;
use App\Bookmarking\Application\UntagBookmark;
use App\Bookmarking\Read\BookmarkDetails;
use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * API: add, confirm or remove a Bookmark's tags. Added and confirmed tags
 * become User Tags. Answers with the Bookmark's tags afterwards.
 */
class BookmarkTagController extends Controller
{
    public function store(Request $request, string $bookmark, CurrentWorkspace $workspace, TagBookmark $tagBookmark, BookmarkDetails $details): JsonResponse
    {
        $request->validate(['tag' => ['required', 'string', 'max:64']]);

        try {
            $tagBookmark->handle($workspace->id(), $bookmark, $request->string('tag')->toString());
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['tag' => 'Enter a tag.']);
        }

        return $this->tags($bookmark, $workspace, $details);
    }

    public function destroy(string $bookmark, string $tag, CurrentWorkspace $workspace, UntagBookmark $untagBookmark, BookmarkDetails $details): JsonResponse
    {
        try {
            $untagBookmark->handle($workspace->id(), $bookmark, $tag);
        } catch (BookmarkNotFound) {
            throw new NotFoundHttpException;
        }

        return $this->tags($bookmark, $workspace, $details);
    }

    private function tags(string $bookmark, CurrentWorkspace $workspace, BookmarkDetails $details): JsonResponse
    {
        $detail = $details->find($workspace->id(), $bookmark) ?? throw new NotFoundHttpException;

        return response()->json(['data' => ['id' => $detail->id, 'tags' => $detail->tags, 'userTags' => $detail->userTags]]);
    }
}
