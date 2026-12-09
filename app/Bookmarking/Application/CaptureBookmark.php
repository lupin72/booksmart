<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\DuplicateCanonicalUrl;
use App\Bookmarking\Domain\ImportId;
use App\Bookmarking\Domain\InvalidUrl;
use App\Identity\Domain\WorkspaceId;
use Closure;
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
        private Dispatcher $events,
    ) {}

    /**
     * Capture does no network I/O: the URL is only normalised. Redirects are
     * followed by Extraction, which may give the Bookmark another Canonical
     * URL. With Provided Content (`$keepProvidedContent`), the callback keeps
     * the content for the new Bookmark before Processing starts. A Bookmark
     * that existed already is returned unchanged.
     *
     * User Tags and the read state are saved with the new Bookmark, before
     * Processing starts, so no Processing step can overwrite them.
     *
     * @param  ?Closure(BookmarkId): void  $keepProvidedContent
     * @param  list<string>  $userTags  blank tags are left out
     * @param  ?bool  $read  whether the new Bookmark is read (null: unread)
     * @param  ?ImportId  $importId  the Import Capturing it, if any
     *
     * @throws InvalidUrl when the URL is malformed or not http(s)
     */
    public function handle(
        WorkspaceId $workspaceId,
        string $url,
        ?Closure $keepProvidedContent = null,
        array $userTags = [],
        ?bool $read = null,
        ?ImportId $importId = null,
    ): Capture {
        $url = trim($url);
        $canonicalUrl = CanonicalUrl::fromString($url);

        $existing = $this->bookmarks->findByCanonicalUrl($workspaceId, $canonicalUrl);

        if ($existing !== null) {
            return new Capture($existing->id, alreadyCaptured: true);
        }

        $bookmark = Bookmark::capture($this->bookmarks->nextIdentity(), $workspaceId, $url, $canonicalUrl, $userTags, $read ?? false, $importId);

        try {
            $this->bookmarks->save($bookmark);
        } catch (DuplicateCanonicalUrl) {
            return new Capture($this->existingId($workspaceId, $canonicalUrl), alreadyCaptured: true);
        }

        if ($keepProvidedContent !== null) {
            $keepProvidedContent($bookmark->id);
        }

        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }

        return new Capture($bookmark->id, alreadyCaptured: false);
    }

    private function existingId(WorkspaceId $workspaceId, CanonicalUrl $canonicalUrl): BookmarkId
    {
        $existing = $this->bookmarks->findByCanonicalUrl($workspaceId, $canonicalUrl);

        assert($existing !== null);

        return $existing->id;
    }
}
