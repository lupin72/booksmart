<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\DuplicateCanonicalUrl;
use App\Bookmarking\Domain\InvalidUrl;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Read\ReadyBookmarks;
use Closure;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * How Processing steps from other contexts move a Bookmark through its
 * Processing state machine. Each method loads the Bookmark, applies one
 * transition, saves it and dispatches the events it recorded, which start
 * the next step.
 *
 * Step jobs extend ProcessingStepListener, which calls begin() and fail();
 * the step's own code calls the matching complete...() method.
 */
final readonly class ProcessingSteps
{
    public function __construct(
        private BookmarkRepository $bookmarks,
        private ProcessingLine $line,
        private Dispatcher $events,
        private ReadyBookmarks $readyBookmarks,
    ) {}

    /**
     * Start the step, or return null when it is not due (the Bookmark is gone,
     * the step already ran, or another step is running), in which case the
     * step job must do nothing.
     */
    public function begin(string $bookmarkId, ProcessingStep $step): ?BookmarkUnderProcessing
    {
        return ConcurrentChanges::reapply(fn () => $this->tryToBegin($bookmarkId, $step));
    }

    private function tryToBegin(string $bookmarkId, ProcessingStep $step): ?BookmarkUnderProcessing
    {
        $bookmark = $this->bookmarks->find(BookmarkId::fromString($bookmarkId));

        if ($bookmark === null || ! $bookmark->processing()->isDue($step)) {
            return null;
        }

        if ($bookmark->processing()->state === ProcessingState::Pending) {
            // Starting Processing takes one of the Workspace's slots; when
            // none is free the Bookmark stays Pending and waits in line.
            $started = $this->line->startOrWait(
                $bookmark->workspaceId,
                $bookmark->id,
                self::concurrencyPerWorkspace(),
                function () use ($bookmark, $step): void {
                    $bookmark->startStep($step);
                    $this->bookmarks->save($bookmark);
                },
            );

            if (! $started) {
                return null;
            }

            $this->dispatchEvents($bookmark);
        } else {
            $bookmark->startStep($step);
            $this->save($bookmark);
        }

        $metadata = $bookmark->metadata();

        return new BookmarkUnderProcessing(
            id: $bookmark->id->value,
            workspaceId: $bookmark->workspaceId->value,
            url: $bookmark->url,
            contentType: $metadata?->contentType,
            title: $metadata?->title,
            language: $metadata?->language,
        );
    }

    /**
     * Extraction found the address the Bookmark's URL leads to in the end:
     * the Bookmark takes that page's Canonical URL. When another Bookmark of
     * the Workspace already has it, the step fails with a reason naming it.
     *
     * @throws ProcessingStepFailed when the page is already saved as another Bookmark
     */
    public function followRedirect(string $bookmarkId, string $finalUrl): void
    {
        try {
            $canonicalUrl = CanonicalUrl::fromString($finalUrl);
        } catch (InvalidUrl) {
            return;
        }

        ConcurrentChanges::reapply(fn () => $this->moveTo($bookmarkId, $canonicalUrl));
    }

    /**
     * @throws ProcessingStepFailed when the page is already saved as another Bookmark
     */
    private function moveTo(string $bookmarkId, CanonicalUrl $canonicalUrl): void
    {
        $bookmark = $this->load($bookmarkId);

        if ($bookmark->canonicalUrl->value === $canonicalUrl->value) {
            return;
        }

        $this->refuseDuplicate($bookmark, $canonicalUrl);
        $bookmark->followRedirect($canonicalUrl);

        try {
            $this->save($bookmark);
        } catch (DuplicateCanonicalUrl) {
            $this->refuseDuplicate($bookmark, $canonicalUrl);

            throw new \RuntimeException("Bookmark [{$bookmarkId}] could not take the Canonical URL [{$canonicalUrl}].");
        }
    }

    public function completeExtraction(string $bookmarkId, BookmarkMetadata $metadata): void
    {
        $this->change($bookmarkId, fn (Bookmark $bookmark) => $bookmark->completeExtraction($metadata));
    }

    /**
     * @param  list<string>  $suggestedTags
     * @param  ?string  $flagReason  set when a Guardrail found something suspicious (the Bookmark is Flagged)
     */
    public function completeEnrichment(string $bookmarkId, array $suggestedTags, int $templateVersion, ?string $flagReason = null): void
    {
        $this->change($bookmarkId, fn (Bookmark $bookmark) => $bookmark->completeEnrichment($suggestedTags, $templateVersion, $flagReason));
    }

    public function completeIndexing(string $bookmarkId): void
    {
        $this->change($bookmarkId, fn (Bookmark $bookmark) => $bookmark->completeIndexing($this->readyBookmarks->find($bookmark->workspaceId, $bookmark->id->value)));
    }

    /**
     * Put the Bookmark in Failed(step, reason). Does nothing when the step is
     * no longer the one running (e.g. a late failure after a retry succeeded).
     */
    public function fail(string $bookmarkId, ProcessingStep $step, string $reason): void
    {
        ConcurrentChanges::reapply(function () use ($bookmarkId, $step, $reason): void {
            $bookmark = $this->bookmarks->find(BookmarkId::fromString($bookmarkId));

            if ($bookmark === null || ! $bookmark->processing()->isDue($step)) {
                return;
            }

            $bookmark->failStep($step, $reason);
            $this->save($bookmark);
        });
    }

    /**
     * Load the Bookmark, apply the change and save it; again on a fresh copy
     * when someone else saved it meanwhile.
     *
     * @param  Closure(Bookmark): void  $change
     *
     * @param-immediately-invoked-callable $change
     */
    private function change(string $bookmarkId, Closure $change): void
    {
        ConcurrentChanges::reapply(function () use ($bookmarkId, $change): void {
            $bookmark = $this->load($bookmarkId);
            $change($bookmark);
            $this->save($bookmark);
        });
    }

    /**
     * @throws ProcessingStepFailed when another Bookmark of the Workspace has the Canonical URL
     */
    private function refuseDuplicate(Bookmark $bookmark, CanonicalUrl $canonicalUrl): void
    {
        $existing = $this->bookmarks->findByCanonicalUrl($bookmark->workspaceId, $canonicalUrl);

        if ($existing !== null && $existing->id->value !== $bookmark->id->value) {
            throw new ProcessingStepFailed("This address leads to a page already saved in this Workspace: {$existing->url}");
        }
    }

    private function load(string $bookmarkId): Bookmark
    {
        return $this->bookmarks->find(BookmarkId::fromString($bookmarkId))
            ?? throw new \RuntimeException("Bookmark [{$bookmarkId}] does not exist.");
    }

    /**
     * How many Bookmarks of one Workspace may be in active Processing at once
     * (config: booksmart.processing.concurrency_per_workspace).
     */
    public static function concurrencyPerWorkspace(): int
    {
        return max(1, config()->integer('booksmart.processing.concurrency_per_workspace', 3));
    }

    private function save(Bookmark $bookmark): void
    {
        $this->bookmarks->save($bookmark);
        $this->dispatchEvents($bookmark);
    }

    private function dispatchEvents(Bookmark $bookmark): void
    {
        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }
    }
}
