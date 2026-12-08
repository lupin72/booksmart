<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\DuplicateCanonicalUrl;
use App\Bookmarking\Domain\InvalidUrl;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Http\FetchFailed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Capture: save a URL as a Bookmark of the Workspace, or find the Bookmark
 * that already has its Canonical URL. Returns straight away; Processing runs
 * in the background, started by the BookmarkCaptured event.
 */
final readonly class CaptureBookmark
{
    public function __construct(
        private BookmarkRepository $bookmarks,
        private GuardedHttpClient $http,
        private Dispatcher $events,
    ) {}

    /**
     * @throws InvalidUrl when the URL is malformed or not http(s)
     */
    public function handle(WorkspaceId $workspaceId, string $url): Capture
    {
        $url = trim($url);
        $canonicalUrl = CanonicalUrl::fromString($url);

        $existing = $this->bookmarks->findByCanonicalUrl($workspaceId, $canonicalUrl)
            ?? $this->bookmarks->findByCanonicalUrl($workspaceId, $canonicalUrl = $this->afterRedirects($url, $canonicalUrl));

        if ($existing !== null) {
            return new Capture($existing->id, alreadyCaptured: true);
        }

        $bookmark = Bookmark::capture($this->bookmarks->nextIdentity(), $workspaceId, $url, $canonicalUrl);

        try {
            $this->bookmarks->save($bookmark);
        } catch (DuplicateCanonicalUrl) {
            return new Capture($this->existingId($workspaceId, $canonicalUrl), alreadyCaptured: true);
        }

        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }

        return new Capture($bookmark->id, alreadyCaptured: false);
    }

    /**
     * The Canonical URL of the page the URL redirects to (short links,
     * http → https, moved pages). When the redirects cannot be followed the
     * Bookmark keeps the URL as captured and Extraction reports the problem.
     */
    private function afterRedirects(string $url, CanonicalUrl $canonicalUrl): CanonicalUrl
    {
        try {
            return CanonicalUrl::fromString($this->http->finalUrl($url));
        } catch (FetchFailed|InvalidUrl) {
            return $canonicalUrl;
        }
    }

    private function existingId(WorkspaceId $workspaceId, CanonicalUrl $canonicalUrl): BookmarkId
    {
        $existing = $this->bookmarks->findByCanonicalUrl($workspaceId, $canonicalUrl);

        assert($existing !== null);

        return $existing->id;
    }
}
