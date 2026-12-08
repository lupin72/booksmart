<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ProcessingStep;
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
        private Dispatcher $events,
    ) {}

    /**
     * Start the step, or return null when it is not due (the Bookmark is gone,
     * the step already ran, or another step is running), in which case the
     * step job must do nothing.
     */
    public function begin(string $bookmarkId, ProcessingStep $step): ?BookmarkUnderProcessing
    {
        $bookmark = $this->bookmarks->find(BookmarkId::fromString($bookmarkId));

        if ($bookmark === null || ! $bookmark->processing()->isDue($step)) {
            return null;
        }

        $bookmark->startStep($step);
        $this->save($bookmark);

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

    public function completeExtraction(string $bookmarkId, BookmarkMetadata $metadata): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeExtraction($metadata);
        $this->save($bookmark);
    }

    /**
     * @param  list<string>  $suggestedTags
     */
    public function completeEnrichment(string $bookmarkId, array $suggestedTags, int $templateVersion): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeEnrichment($suggestedTags, $templateVersion);
        $this->save($bookmark);
    }

    public function completeIndexing(string $bookmarkId): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeIndexing();
        $this->save($bookmark);
    }

    /**
     * Put the Bookmark in Failed(step, reason). Does nothing when the step is
     * no longer the one running (e.g. a late failure after a retry succeeded).
     */
    public function fail(string $bookmarkId, ProcessingStep $step, string $reason): void
    {
        $bookmark = $this->bookmarks->find(BookmarkId::fromString($bookmarkId));

        if ($bookmark === null || ! $bookmark->processing()->isDue($step)) {
            return;
        }

        $bookmark->failStep($step, $reason);
        $this->save($bookmark);
    }

    private function load(string $bookmarkId): Bookmark
    {
        return $this->bookmarks->find(BookmarkId::fromString($bookmarkId))
            ?? throw new \RuntimeException("Bookmark [{$bookmarkId}] does not exist.");
    }

    private function save(Bookmark $bookmark): void
    {
        $this->bookmarks->save($bookmark);

        foreach ($bookmark->releaseEvents() as $event) {
            $this->events->dispatch($event);
        }
    }
}
