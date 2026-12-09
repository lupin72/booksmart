<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\CaptureBookmark;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\InvalidUrl;
use App\Identity\CurrentWorkspace;
use App\Identity\Read\WorkspaceMemberships;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quick Capture from outside the app: the bookmarklet and the PWA Web Share
 * Target both open this route with the page to save, and the Member lands on
 * the Bookmark with a confirmation. It is a GET so that a Member who is not
 * signed in is sent to sign-in and comes back here to finish the Capture.
 *
 * Because it is a GET, any other site could link a signed-in Member here.
 * So it Captures straight away only when the request cannot come from
 * another site: the share sheet and the address bar (Sec-Fetch-Site "none"),
 * the app itself ("same-origin"), or the Member's own bookmarklet, whose
 * address is signed for them. Anything else shows the address and asks the
 * Member to confirm, which posts the usual Capture form (CSRF-protected).
 */
class QuickCaptureController extends Controller
{
    /**
     * Query parameters the bookmarklet and the share sheet add to the
     * signed address.
     */
    private const array SHARED_FIELDS = ['url', 'text', 'title'];

    public function __invoke(Request $request, #[CurrentUser] User $user, CurrentWorkspace $workspace, CaptureBookmark $capture, WorkspaceMemberships $memberships): RedirectResponse|Response
    {
        $url = $this->sharedUrl($request);

        try {
            CanonicalUrl::fromString($url);
        } catch (InvalidUrl) {
            return to_route('bookmarks.index')->withErrors(['url' => 'Enter a web address starting with http:// or https://.']);
        }

        if (! $this->comesFromTheMember($request, $user)) {
            return Inertia::render('bookmarks/confirm-capture', [
                'url' => $url,
                'workspace' => $memberships->find($user, $workspace->id()->value)?->name,
            ]);
        }

        $result = $capture->handle($workspace->id(), $url);

        return to_route('bookmarks.show', $result->bookmarkId->value)
            ->with('status', $result->alreadyCaptured ? 'already-captured' : 'captured');
    }

    private function comesFromTheMember(Request $request, User $user): bool
    {
        if (in_array($request->header('Sec-Fetch-Site'), ['none', 'same-origin'], true)) {
            return true;
        }

        return $request->query('member') === (string) $user->id
            && $request->hasValidSignatureWhileIgnoring(self::SHARED_FIELDS);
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
