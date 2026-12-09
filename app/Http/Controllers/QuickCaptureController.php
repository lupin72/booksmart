<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\CaptureBookmark;
use App\Bookmarking\Domain\InvalidUrl;
use App\Identity\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Quick Capture from outside the app: the bookmarklet and the PWA Web Share
 * Target both open this route with the page to save, and the Member lands on
 * the Bookmark with a confirmation. It is a GET so that a Member who is not
 * signed in is sent to sign-in and comes back here to finish the Capture.
 */
class QuickCaptureController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $workspace, CaptureBookmark $capture): RedirectResponse
    {
        try {
            $result = $capture->handle($workspace->id(), $this->sharedUrl($request));
        } catch (InvalidUrl) {
            return to_route('bookmarks.index')->withErrors(['url' => 'Enter a web address starting with http:// or https://.']);
        }

        return to_route('bookmarks.show', $result->bookmarkId->value)
            ->with('status', $result->alreadyCaptured ? 'already-captured' : 'captured');
    }

    /**
     * The bookmarklet sends `url`. A Web Share Target receives `url`, `text`
     * and `title`, and many phone apps (X, Instagram) leave `url` empty and
     * put the link inside `text`, so the first http(s) link found there is
     * used.
     */
    private function sharedUrl(Request $request): string
    {
        $url = trim($request->string('url')->toString());

        if ($url !== '') {
            return $url;
        }

        foreach (['text', 'title'] as $field) {
            if (preg_match('~https?://\S+~i', $request->string($field)->toString(), $match) === 1) {
                return $match[0];
            }
        }

        return '';
    }
}
