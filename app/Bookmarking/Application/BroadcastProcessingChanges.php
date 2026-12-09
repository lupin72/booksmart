<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Domain\ProcessingStepStarted;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkEnriched;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Events\ContentExtracted;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Turns every change of a Bookmark's Processing state into a
 * BookmarkProcessingChanged broadcast, so open pages update live.
 */
final readonly class BroadcastProcessingChanges
{
    /**
     * The domain events that change a Bookmark's Processing state.
     *
     * @var list<class-string<BookmarkEvent>>
     */
    public const array EVENTS = [
        BookmarkCaptured::class,
        ProcessingStepStarted::class,
        ContentExtracted::class,
        BookmarkEnriched::class,
        BookmarkIndexed::class,
        BookmarkProcessingFailed::class,
        BookmarkProcessingResumed::class,
    ];

    public function __construct(private Dispatcher $events) {}

    public function handle(BookmarkEvent $event): void
    {
        $state = match (true) {
            $event instanceof BookmarkCaptured => ProcessingState::Pending,
            $event instanceof ProcessingStepStarted => ProcessingStep::from($event->step)->state(),
            $event instanceof ContentExtracted => ProcessingStep::Extracting->leadsTo(),
            $event instanceof BookmarkEnriched => ProcessingStep::Enriching->leadsTo(),
            $event instanceof BookmarkIndexed => ProcessingStep::Indexing->leadsTo(),
            $event instanceof BookmarkProcessingFailed => ProcessingState::Failed,
            $event instanceof BookmarkProcessingResumed => $event->reprocess ? ProcessingState::Pending : ProcessingStep::from($event->step)->state(),
            default => null,
        };

        if ($state === null) {
            return;
        }

        $this->events->dispatch(new BookmarkProcessingChanged(
            workspaceId: $event->workspaceId,
            bookmarkId: $event->bookmarkId,
            state: $state->value,
            failedStep: $event instanceof BookmarkProcessingFailed ? $event->step : null,
            failureReason: $event instanceof BookmarkProcessingFailed ? $event->reason : null,
        ));
    }
}
