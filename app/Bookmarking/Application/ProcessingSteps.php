<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Read\ReadyBookmarks;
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

    public function completeExtraction(string $bookmarkId, BookmarkMetadata $metadata): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeExtraction($metadata);
        $this->save($bookmark);
    }

    /**
     * @param  list<string>  $suggestedTags
     * @param  ?string  $flagReason  set when a Guardrail found something suspicious (the Bookmark is Flagged)
     */
    public function completeEnrichment(string $bookmarkId, array $suggestedTags, int $templateVersion, ?string $flagReason = null): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeEnrichment($suggestedTags, $templateVersion, $flagReason);
        $this->save($bookmark);
    }

    public function completeIndexing(string $bookmarkId): void
    {
        $bookmark = $this->load($bookmarkId);
        $bookmark->completeIndexing($this->readyBookmarks->find($bookmark->workspaceId, $bookmark->id->value));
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
