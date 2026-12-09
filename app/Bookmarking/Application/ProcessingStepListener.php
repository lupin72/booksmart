<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\ProcessingStep;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/**
 * A Processing step: an idempotent queued listener of the event that
 * finishes the previous step (ADR-0005). Register it in its context's
 * service provider together with BookmarkProcessingResumed, which starts it
 * again on Retry or Reprocess, e.g.
 * `Event::listen([ContentExtracted::class, BookmarkProcessingResumed::class], EnrichBookmark::class)`.
 * A BookmarkProcessingResumed for another step is ignored.
 *
 * The listener does nothing unless its step is due, so a duplicate or late
 * delivery is harmless. `perform()` does the work and calls the matching
 * `ProcessingSteps::complete...()`; throwing ProcessingStepFailed puts the
 * Bookmark in Failed(step, reason) at once. Any other exception is retried
 * and, once the tries are used up, fails the step with a generic reason.
 */
abstract class ProcessingStepListener implements ShouldQueue
{
    abstract protected function step(): ProcessingStep;

    /**
     * @throws ProcessingStepFailed
     */
    abstract protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void;

    public function handle(BookmarkEvent $event): void
    {
        if ($event instanceof BookmarkProcessingResumed && $event->step !== $this->step()->value) {
            return;
        }

        $steps = app(ProcessingSteps::class);
        $bookmark = $steps->begin($event->bookmarkId, $this->step());

        if ($bookmark === null) {
            return;
        }

        try {
            ProcessingScope::run($bookmark->workspaceId, $bookmark->id, $this->step()->value, fn () => $this->perform($bookmark, $steps));
        } catch (ProcessingStepFailed $e) {
            $steps->fail($bookmark->id, $this->step(), $e->getMessage());
        }
    }

    /**
     * Attempts before the step fails (config: booksmart.processing.tries).
     */
    public function tries(): int
    {
        return config()->integer('booksmart.processing.tries', 3);
    }

    /**
     * Seconds to wait before each retry (config: booksmart.processing.backoff).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        /** @var list<int> */
        return config()->array('booksmart.processing.backoff', [10, 60]);
    }

    public function failed(BookmarkEvent $event, Throwable $exception): void
    {
        app(ProcessingSteps::class)->fail($event->bookmarkId, $this->step(), $this->unexpectedFailureReason());
    }

    protected function unexpectedFailureReason(): string
    {
        return 'Something went wrong while '.$this->step()->value.'. Try again later.';
    }
}
