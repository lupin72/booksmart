<?php

namespace App\Http\Controllers\Api;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\CaptureBookmark;
use App\Bookmarking\Application\DeleteBookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\InvalidUrl;
use App\Bookmarking\Read\BookmarkDetails;
use App\Bookmarking\Read\BookmarkPages;
use App\Enrichment\Read\Digests;
use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Ingestion\Application\KeepProvidedContent;
use App\Ingestion\Read\Contents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * API: Capture (with optional Provided Content), list, read and delete the
 * Bookmarks of the API Token's Workspace.
 */
class BookmarkController extends Controller
{
    public function index(Request $request, CurrentWorkspace $workspace, BookmarkPages $pages): JsonResponse
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $pages->page($workspace->id(), $request->integer('page', 1), $request->integer('per_page', 25));

        return response()->json([
            'data' => $page->bookmarks,
            'meta' => ['page' => $page->page, 'perPage' => $page->perPage, 'total' => $page->total, 'lastPage' => $page->lastPage()],
        ]);
    }

    public function store(Request $request, CurrentWorkspace $workspace, CaptureBookmark $capture, KeepProvidedContent $keep, BookmarkDetails $details, Contents $contents, Digests $digests): JsonResponse
    {
        $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'provided_content' => ['sometimes', 'nullable', 'string'],
        ], [
            'url.url' => 'Enter a web address starting with http:// or https://.',
        ]);

        $workspaceId = $workspace->id();
        $providedContent = $request->filled('provided_content') ? $request->string('provided_content')->toString() : null;

        if ($providedContent !== null) {
            $keep->check($providedContent);
        }

        try {
            $result = $capture->handle(
                $workspaceId,
                $request->string('url')->toString(),
                $providedContent === null ? null : fn (BookmarkId $id) => $keep->handle($workspaceId->value, $id->value, $providedContent),
            );
        } catch (InvalidUrl) {
            throw ValidationException::withMessages(['url' => 'Enter a web address starting with http:// or https://.']);
        }

        return response()->json(
            ['data' => [...$this->detail($result->bookmarkId->value, $workspace, $details, $contents, $digests), 'alreadyCaptured' => $result->alreadyCaptured]],
            $result->alreadyCaptured ? 200 : 201,
        );
    }

    /**
     * Hard delete: the Bookmark and everything kept about it are gone.
     */
    public function destroy(string $bookmark, CurrentWorkspace $workspace, DeleteBookmark $delete): Response
    {
        try {
            $delete->handle($workspace->id(), $bookmark);
        } catch (BookmarkNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        }

        return response()->noContent();
    }

    public function show(string $bookmark, CurrentWorkspace $workspace, BookmarkDetails $details, Contents $contents, Digests $digests): JsonResponse
    {
        return response()->json(['data' => $this->detail($bookmark, $workspace, $details, $contents, $digests)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(string $bookmarkId, CurrentWorkspace $workspace, BookmarkDetails $details, Contents $contents, Digests $digests): array
    {
        $workspaceId = $workspace->id();
        $detail = $details->find($workspaceId, $bookmarkId) ?? throw new NotFoundHttpException;

        return [
            'id' => $detail->id,
            'url' => $detail->url,
            'title' => $detail->title,
            'contentType' => $detail->contentType,
            'author' => $detail->author,
            'publishedAt' => $detail->publishedAt,
            'language' => $detail->language,
            'imageUrl' => $detail->imageUrl,
            'processing' => $detail->processing,
            'tags' => $detail->tags,
            'userTags' => $detail->userTags,
            'capturedAt' => $detail->capturedAt,
            'content' => $contents->find($workspaceId, $bookmarkId),
            'digest' => $digests->find($workspaceId, $bookmarkId),
        ];
    }
}
