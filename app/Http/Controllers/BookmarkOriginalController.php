<?php

namespace App\Http\Controllers;

use App\Identity\CurrentWorkspace;
use App\Ingestion\Read\Originals;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downloads a Bookmark's stored original file (a PDF), for Members of its Workspace only.
 */
class BookmarkOriginalController extends Controller
{
    public function __invoke(string $bookmark, CurrentWorkspace $workspace, Originals $originals, Filesystems $filesystems): StreamedResponse
    {
        $original = $originals->find($workspace->id(), $bookmark) ?? throw new NotFoundHttpException;
        $disk = $filesystems->disk($original->disk);

        if (! $disk->exists($original->path)) {
            throw new NotFoundHttpException;
        }

        return $disk->download($original->path, $original->filename, [
            'Content-Type' => $original->mediaType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
